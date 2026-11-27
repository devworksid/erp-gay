@extends('layouts.branch-manager')

@section('title', 'Manajemen Akun')

@section('content')
<div x-data="{ 
    showDeleteModal: false, 
    deleteUrl: '', 
    accountName: '',
    openDeleteModal(url, name) {
        this.deleteUrl = url;
        this.accountName = name;
        this.showDeleteModal = true;
    }
}">
    <!-- Header Section -->
    <div class="bg-gradient-to-br from-blue-800 via-blue-900 to-indigo-900 text-white -mt-20 lg:-mt-8 -mx-4 sm:-mx-6 lg:-mx-8 px-4 sm:px-6 lg:px-8 pt-20 lg:pt-14 pb-24 relative overflow-hidden">
        <div class="absolute top-0 right-0 w-96 h-96 bg-white/5 rounded-full -mr-32 -mt-32 blur-3xl"></div>
        <div class="absolute bottom-0 left-0 w-64 h-64 bg-blue-500/10 rounded-full -ml-32 -mb-32 blur-3xl"></div>
        
        <div class="relative z-10 flex flex-col md:flex-row justify-between items-start md:items-end gap-6">
            <div>
                <p class="text-blue-200 text-sm font-semibold mb-1 uppercase tracking-wider">Management</p>
                <h1 class="text-2xl sm:text-3xl md:text-4xl font-bold mb-2">Manajemen Akun</h1>
                <nav class="flex items-center text-sm text-blue-200">
                    <a href="{{ route('branch-manager.dashboard') }}" class="hover:text-white transition-colors">Dashboard</a>
                    <svg class="w-4 h-4 mx-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    <span class="text-white font-medium">Akun</span>
                </nav>
            </div>
            
            <a href="{{ route('branch-manager.accounts.create') }}" 
               class="inline-flex items-center justify-center gap-2 bg-white text-blue-900 font-bold px-6 py-3 rounded-lg shadow-lg hover:bg-blue-50 transition-all">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                Tambah Akun
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="bg-gradient-to-br from-gray-50 to-gray-100 min-h-screen -mx-4 sm:-mx-6 lg:-mx-8 px-4 sm:px-6 lg:px-8 pb-8">
        <div class="-mt-12 md:-mt-8 pb-8 relative z-20">
        
            @if(session('success'))
            <div class="bg-emerald-50 border border-emerald-200 rounded-xl flex items-center gap-3 p-4 mb-6 shadow-sm">
                <svg class="w-6 h-6 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <p class="text-sm font-semibold text-emerald-800">{{ session('success') }}</p>
            </div>
            @endif

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Coordinator Area</p>
                            <p class="text-3xl font-bold text-blue-600 mt-1">{{ \App\Models\User::where('role', 'coordinator_area')->count() }}</p>
                            <p class="text-xs text-gray-500 mt-1">Semua Area</p>
                        </div>
                        <div class="bg-blue-50 p-3 rounded-lg">
                            <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total PIC Area</p>
                            <p class="text-3xl font-bold text-purple-600 mt-1">{{ \App\Models\User::where('role', 'pic_area')->count() }}</p>
                            <p class="text-xs text-gray-500 mt-1">Semua Area</p>
                        </div>
                        <div class="bg-purple-50 p-3 rounded-lg">
                            <svg class="w-8 h-8 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-600">Total Akun Aktif</p>
                            <p class="text-3xl font-bold text-emerald-600 mt-1">{{ \App\Models\User::whereIn('role', ['coordinator_area', 'pic_area'])->where('is_active', true)->count() }}</p>
                            <p class="text-xs text-gray-500 mt-1">Semua Area</p>
                        </div>
                        <div class="bg-emerald-50 p-3 rounded-lg">
                            <svg class="w-8 h-8 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content Card -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6">
                <!-- Search -->
                <div class="mb-6">
                    <form action="{{ route('branch-manager.accounts.index') }}" method="GET" class="relative max-w-md">
                        <svg class="absolute left-4 top-1/2 transform -translate-y-1/2 w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                        </svg>
                        <input type="text" 
                               name="search"
                               value="{{ request('search') }}"
                               placeholder="Cari nama, username..." 
                               class="w-full pl-12 pr-4 py-2.5 rounded-lg border border-gray-300 focus:border-blue-500 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </form>
                </div>

                <!-- Desktop Table -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-600">
                        <thead>
                            <tr class="text-xs font-semibold text-gray-500 uppercase tracking-wider border-b border-gray-100">
                                <th class="px-6 py-4">No</th>
                                <th class="px-6 py-4">Nama Akun</th>
                                <th class="px-6 py-4">Username</th>
                                <th class="px-6 py-4">No. HP</th>
                                <th class="px-6 py-4">Area</th>
                                <th class="px-6 py-4">Role</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            @forelse($accounts as $index => $account)
                            <tr class="hover:bg-gray-50 transition-colors">
                                <td class="px-6 py-4 text-gray-400">{{ $accounts->firstItem() + $index }}</td>
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-blue-100 flex items-center justify-center">
                                            <span class="text-blue-600 font-bold text-xs">{{ strtoupper(substr($account->name, 0, 1)) }}</span>
                                        </div>
                                        <p class="font-semibold text-gray-800">{{ $account->name }}</p>
                                    </div>
                                </td>
                                <td class="px-6 py-4 font-medium">{{ $account->username }}</td>
                                <td class="px-6 py-4">
                                    <span class="text-sm font-medium text-gray-700">{{ $account->phone ?? '-' }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-sm font-medium text-gray-700">{{ $account->area ?? '-' }}</span>
                                </td>
                                <td class="px-6 py-4">
                                    @if($account->role === 'coordinator_area')
                                        <span class="text-blue-600 font-bold text-sm">Coordinator Area</span>
                                    @else
                                        <span class="text-purple-600 font-bold text-sm">PIC Area</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    @if($account->is_active)
                                        <span class="text-emerald-600 font-bold text-sm">Aktif</span>
                                    @else
                                        <span class="text-red-600 font-bold text-sm">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <a href="{{ route('branch-manager.accounts.show', $account) }}" 
                                       class="text-blue-600 hover:text-blue-800 font-semibold text-sm transition-colors">
                                        Detail
                                    </a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                        </svg>
                                        <p class="text-sm font-medium">Belum Ada Akun</p>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="md:hidden space-y-4">
                    @forelse($accounts as $account)
                    <div class="bg-gray-50 rounded-lg p-4 border border-gray-100">
                        <div class="flex items-start gap-3 mb-3">
                            <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0">
                                <span class="text-blue-600 font-bold">{{ strtoupper(substr($account->name, 0, 1)) }}</span>
                            </div>
                            <div class="flex-1">
                                <div class="flex justify-between items-start">
                                    <h3 class="font-bold text-gray-800">{{ $account->name }}</h3>
                                    @if($account->is_active)
                                        <span class="text-xs font-bold text-emerald-600">Aktif</span>
                                    @else
                                        <span class="text-xs font-bold text-red-600">Nonaktif</span>
                                    @endif
                                </div>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    @if($account->role === 'coordinator_area') Coordinator Area
                                    @else PIC Area
                                    @endif
                                </p>
                            </div>
                        </div>
                        
                        <div class="space-y-2 mb-4 text-xs bg-white p-3 rounded-lg border border-gray-100">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Username</span>
                                <span class="font-medium text-gray-800">{{ $account->username }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">No. HP</span>
                                <span class="font-medium text-gray-800">{{ $account->phone ?? '-' }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Area</span>
                                <span class="font-medium text-gray-800">{{ $account->area ?? '-' }}</span>
                            </div>
                        </div>
                        
                        <div class="flex justify-end">
                            <a href="{{ route('branch-manager.accounts.show', $account) }}" 
                               class="text-xs font-semibold text-blue-600 hover:text-blue-700">
                                Detail
                            </a>
                        </div>
                    </div>
                    @empty
                    <div class="flex flex-col items-center justify-center text-gray-400 py-10">
                        <svg class="w-12 h-12 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                        <p class="text-sm font-medium">Belum Ada Akun</p>
                    </div>
                    @endforelse
                </div>

                <!-- Pagination -->
                @if($accounts->hasPages())
                <div class="mt-6 pt-6 border-t border-gray-100">
                    {{ $accounts->links('vendor.pagination.custom') }}
                </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div x-show="showDeleteModal" 
         class="fixed inset-0 z-50 overflow-y-auto" 
         style="display: none;"
         x-cloak>
        <div x-show="showDeleteModal" class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity"></div>
        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
            <div x-show="showDeleteModal"
                 class="relative transform overflow-hidden rounded-xl bg-white text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-lg"
                 @click.away="showDeleteModal = false">
                <div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                            <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                        </div>
                        <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                            <h3 class="text-lg font-bold leading-6 text-gray-900">Hapus Akun</h3>
                            <div class="mt-2">
                                <p class="text-sm text-gray-500">Apakah Anda yakin ingin menghapus akun <span class="font-bold text-gray-900" x-text="accountName"></span>?</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                     <form :action="deleteUrl" method="POST" class="inline-block w-full sm:w-auto">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex w-full justify-center rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-red-500 sm:ml-3 sm:w-auto transition-colors">Ya, Hapus</button>
                    </form>
                    <button type="button" @click="showDeleteModal = false" class="mt-3 inline-flex w-full justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:mt-0 sm:w-auto transition-colors">Batal</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
