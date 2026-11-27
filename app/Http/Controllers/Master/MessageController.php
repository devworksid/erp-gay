<?php

namespace App\Http\Controllers\Master;

use App\Enums\MessageCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ReplyMessageRequest;
use App\Http\Requests\Master\StoreMessageRequest;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\User;
use App\Policies\MessageThreadPolicy;
use App\Services\MessageInboxService;
use App\Services\MessageRelatedResolver;
use App\Services\MessageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Message Box internal (role master): percakapan tiket dengan ASM. Polling ringan, tanpa websocket.
 * Akses per percakapan lewat MessageThreadPolicy (siap dipakai sisi ASM nanti).
 */
class MessageController extends Controller
{
    public function __construct(
        private readonly MessageService $messages,
        private readonly MessageInboxService $inbox,
        private readonly MessageRelatedResolver $related,
    ) {}

    public function index(Request $request): View
    {
        $viewer = $request->user();
        $asms = $this->inbox->asmOptions();
        $filters = $this->inbox->filters($request->query(), $asms);

        return view('master.messages.index', [
            'filters' => $filters,
            'threads' => $this->inbox->paginate($viewer, $filters),
            'total' => $this->inbox->total($viewer),
            'stats' => $this->inbox->stats($viewer),
            'asms' => $asms,
            'statuses' => MessageInboxService::STATUSES,
            'categories' => MessageCategory::options(),
            'relatedInfo' => $filters['related'] ? $this->related->describe($this->related->resolve($filters['related']['alias'], $filters['related']['id'])) : null,
        ]);
    }

    /** Prefill lewat query: asm_id, category, subject, related_type, related_id. */
    public function create(Request $request): View
    {
        $alias = $request->query('related_type');
        $related = is_string($alias) ? $this->related->resolve($alias, $request->query('related_id')) : null;
        $category = (string) $request->query('category', '');

        return view('master.messages.create', [
            'recipients' => $this->inbox->recipientOptions(),
            'categories' => MessageCategory::options(),
            'prefill' => [
                'asm_id' => ctype_digit((string) $request->query('asm_id')) ? (int) $request->query('asm_id') : null,
                'category' => MessageCategory::tryFrom($category)?->value ?? '',
                'subject' => mb_substr((string) $request->query('subject', ''), 0, 150),
                'related_type' => $related ? $alias : null,
                'related_id' => $related?->getKey(),
            ],
            'relatedInfo' => $this->related->describe($related),
        ]);
    }

    public function store(StoreMessageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $thread = $this->messages->startThread(
            $request->user(),
            User::query()->findOrFail($data['asm_id']),
            $data['subject'],
            $data['category'],
            $data['body'],
            $request->uploadedFiles(),
            $this->related->resolve($data['related_type'] ?? null, $data['related_id'] ?? null),
        );

        return redirect()->route('master.messages.show', $thread)->with('success', 'Pesan terkirim.');
    }

    public function show(Request $request, MessageThread $thread): View
    {
        Gate::authorize('view', $thread);
        $viewer = $request->user();

        $thread->load([
            'asm' => fn ($q) => $q->select('id', 'name', 'username', 'role', 'area_id', 'deleted_at'),
            'asm.area:id,name',
            'asm.activeAreas:areas.id,areas.name',
            'creator:id,name',
            'closer:id,name',
            'messages.user:id,name,role',
            'messages.attachments',
            'related',
        ]);
        $this->messages->markRead($thread, $viewer);

        return view('master.messages.show', [
            'thread' => $thread,
            'viewer' => $viewer,
            'asmArea' => MessageInboxService::areaOf($thread->asm),
            'relatedInfo' => $this->related->describe($thread->related),
        ]);
    }

    public function reply(ReplyMessageRequest $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('view', $thread);

        if (! $thread->isOpen()) {
            return redirect()->route('master.messages.show', $thread)
                ->with('error', 'Percakapan ini sudah selesai. Buka kembali untuk membalas.');
        }

        try {
            $this->messages->reply($thread, $request->user(), $request->validated('body'), $request->uploadedFiles());
        } catch (ValidationException $e) {
            return redirect()->route('master.messages.show', $thread)->withErrors($e->errors())->withInput();
        }

        return redirect()->to(route('master.messages.show', $thread).'#pesan-terbaru');
    }

    public function close(Request $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('close', $thread);
        $this->messages->close($thread, $request->user());

        return redirect()->route('master.messages.show', $thread)->with('success', 'Percakapan ditandai selesai.');
    }

    public function reopen(Request $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('close', $thread);
        $this->messages->reopen($thread, $request->user());

        return redirect()->route('master.messages.show', $thread)->with('success', 'Percakapan dibuka kembali.');
    }

    /** Pesan setelah id tertentu (polling 15 detik), sekaligus markRead. */
    public function poll(Request $request, MessageThread $thread): JsonResponse
    {
        Gate::authorize('view', $thread);
        $after = ctype_digit((string) $request->query('after')) ? (int) $request->query('after') : 0;
        $viewer = $request->user();

        $new = $thread->messages()
            ->where('id', '>', $after)
            ->with(['user:id,name,role', 'attachments'])
            ->limit(100)
            ->get();

        if ($new->isNotEmpty()) {
            $this->messages->markRead($thread, $viewer);
        }

        return response()->json([
            'status' => $thread->status->value,
            'messages' => $new->map(fn (Message $m) => [
                'id' => $m->id,
                'day' => self::dayKey($m),
                'day_label' => self::dayLabel($m->created_at),
                'html' => view('master.messages._message', ['message' => $m, 'thread' => $thread, 'viewer' => $viewer])->render(),
            ])->values(),
        ]);
    }

    /** Lihat (inline) / unduh (?unduh=1) lampiran: hanya peserta percakapan. */
    public function attachment(Request $request, MessageAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message.thread');
        abort_unless(app(MessageThreadPolicy::class)->viewAttachment($request->user(), $attachment), 403);

        $disk = Storage::disk(MessageAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = ['Content-Type' => $attachment->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600'];

        return $request->boolean('unduh')
            ? $disk->download($attachment->path, $attachment->original_name, $headers)
            : $disk->response($attachment->path, $attachment->original_name, $headers);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->messages->unreadCountFor($request->user())]);
    }

    // ------------------------------------------------------------------

    public static function dayKey(Message $message): string
    {
        return CarbonImmutable::instance($message->created_at)->timezone('Asia/Jakarta')->toDateString();
    }

    /** "Hari ini", "Kemarin", "12 Nov 2026". */
    public static function dayLabel(\DateTimeInterface $at): string
    {
        $day = CarbonImmutable::instance($at)->timezone('Asia/Jakarta')->startOfDay();
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        return match (true) {
            $day->equalTo($today) => 'Hari ini',
            $day->equalTo($today->subDay()) => 'Kemarin',
            default => $day->locale('id')->isoFormat('D MMM YYYY'),
        };
    }

    /** Waktu ringkas di daftar: "10.24" (hari ini), "Kemarin", "12 Nov" (tahun ini), "12 Nov 2025". */
    public static function shortTime(?\DateTimeInterface $at): string
    {
        if (! $at) {
            return '';
        }
        $local = CarbonImmutable::instance($at)->timezone('Asia/Jakarta')->locale('id');
        $today = CarbonImmutable::now('Asia/Jakarta');

        return match (true) {
            $local->isSameDay($today) => $local->format('H.i'),
            $local->isSameDay($today->subDay()) => 'Kemarin',
            $local->isSameYear($today) => $local->isoFormat('D MMM'),
            default => $local->isoFormat('D MMM YYYY'),
        };
    }
}
