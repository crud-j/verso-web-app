<!-- Notifications -->
<section x-show="currentView==='notifications'" x-transition class="flex-1 p-4 md:p-8 flex flex-col h-full overflow-hidden relative">
    
    <!-- Atmospheric Background -->
    <div class="absolute inset-0 pointer-events-none z-0">
        <div class="absolute top-[-10%] right-[-10%] w-[500px] h-[500px] bg-orange-900/10 rounded-full blur-[120px] mix-blend-screen"></div>
        <div class="absolute bottom-[-10%] left-[-10%] w-[600px] h-[600px] bg-[#050505] rounded-full blur-[150px]"></div>
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0MDAiIGhlaWdodD0iNDAwIj48ZmlsdGVyIGlkPSJhIj48ZmVUdXJidWxlbmNlIGJhc2VGcmVxdWVuY3k9Ii44IiBudW1PY3RhdmVzPSI0IiBzdGl0Y2hUaWxlcz0ic3RpdGNoIiByZXN1bHQ9Im5vaXNlIi8+PGZlQ29sb3JNYXRyaXggdHlwZT0ic2F0dXJhdGUiIHZhbHVlPSIwIi8+PGZlQ29tcG9uZW50VHJhbnNmZXI+PGZlRnVuY1IgdHlwZT0ibGluZWFyIiBzbG9wZT0iLjEiLz48ZmVGdW5jRyB0eXBlPSJsaW5lYXIiIHNsb3BlPSIuMSIvPjxmZUZ1bmNCIHR5cGU9ImxpbmVhciIgc2xvcGU9Ii4xIi8+PC9mZUNvbXBvbmVudFRyYW5zZmVyPjxmZUJsZW5kIGluMj0iU291cmNlR3JhcGhpYyIgbW9kZT0ic29mdC1saWdodCIvPjwvZmlsdGVyPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbHRlcj0idXJsKCNhKSIvPjwvc3ZnPg==')] opacity-10 mix-blend-overlay"></div>
    </div>

    <header class="flex flex-col md:flex-row justify-between items-center mb-8 flex-shrink-0 relative z-10 gap-4">
        <h2 class="text-3xl font-black text-white tracking-tight drop-shadow-md self-start md:self-auto">Notifications</h2>
        
        <div class="flex items-center gap-4 w-full md:w-auto">
            <!-- Hidden Theme Switch (Preserved logic but hidden for specific Dark UI request) -->
            <div class="theme-switch-wrapper hidden">
                <input id="checkbox2" type="checkbox" @change="toggleTheme()" :checked="isDark"/>
            </div>

            <div class="relative flex-1 md:flex-none group">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-500 group-focus-within:text-orange-500 transition-colors">search</span>
                <input class="pl-10 pr-4 py-2.5 w-full md:w-72 rounded-xl bg-[#0a0a0a]/60 border border-white/5 text-white placeholder-stone-600 focus:outline-none focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 focus:bg-black transition-all duration-300 backdrop-blur-md" 
                       placeholder="Search alerts..." type="text" x-model="notificationSearch" @input="filterNotifications"/>
            </div>
            
            <div class="flex items-center gap-3 pl-2 border-l border-white/5">
                <div class="relative group cursor-pointer">
                    <div class="absolute inset-0 bg-orange-500 blur-lg opacity-0 group-hover:opacity-20 transition-opacity rounded-full"></div>
                    <img alt="User Avatar" class="w-10 h-10 rounded-full border border-white/10 relative z-10" :src="profile.avatar"/>
                </div>
            </div>
        </div>
    </header>

    <div class="flex-1 flex flex-col relative z-10 overflow-hidden">
        <div class="rounded-[2rem] flex-1 flex flex-col border border-white/5 shadow-[0_8px_32px_0_rgba(0,0,0,0.5)] bg-gradient-to-br from-white/5 via-black/50 to-black/80 backdrop-blur-[50px] overflow-hidden">
            
            <!-- Filters & Actions Toolbar -->
            <div class="flex flex-col md:flex-row justify-between items-center p-6 border-b border-white/5 bg-white/[0.02] gap-4">
                <div class="flex items-center gap-2 p-1 bg-black/40 rounded-xl border border-white/5 overflow-x-auto w-full md:w-auto scrollbar-hide">
                    <template x-for="filter in ['All', 'Unread', 'Promotions', 'System Alerts']">
                        <button @click="activeNotificationFilter = filter" 
                                class="px-4 py-1.5 rounded-lg text-xs font-bold transition-all duration-300 whitespace-nowrap"
                                :class="activeNotificationFilter === filter ? 'bg-stone-800 text-white shadow-lg border border-white/10' : 'text-stone-500 hover:text-stone-300 hover:bg-white/5'">
                            <span x-text="filter"></span>
                        </button>
                    </template>
                </div>

                <div class="flex items-center gap-4 w-full md:w-auto justify-end">
                    <button @click="markAllNotificationsRead()" class="text-xs font-bold text-stone-500 hover:text-orange-400 transition-colors uppercase tracking-wider">Mark all read</button>
                    <button @click="showConfirmClearModal = true" class="px-4 py-2 rounded-xl text-xs font-bold transition-all duration-300 bg-red-500/5 text-red-400 border border-red-500/10 hover:bg-red-500/10 hover:border-red-500/30 flex items-center gap-2 group">
                        <span class="material-symbols-outlined text-sm group-hover:rotate-12 transition-transform">delete_sweep</span>
                        Clear
                    </button>
                </div>
            </div>

            <!-- Scrollable List -->
            <div class="overflow-y-auto scrollbar-hide flex-grow p-4 md:p-6">
                <ul class="space-y-3">
                    <template x-for="notification in filteredNotifications" :key="notification.id" x-cloak>
                        <li @click="openNotificationDetail(notification)" 
                            class="group relative flex items-center p-4 rounded-2xl transition-all duration-500 cursor-pointer overflow-hidden border"
                            :class="{
                                'bg-black/20 border-white/5 opacity-60 hover:opacity-100 hover:bg-white/5': notification.read,
                                'bg-gradient-to-r from-stone-900 to-black border-orange-500/30 shadow-[0_4px_20px_-5px_rgba(0,0,0,0.5)]': !notification.read
                            }">
                            
                            <!-- Unread Indicator Glow -->
                            <div x-show="!notification.read" class="absolute left-0 top-0 bottom-0 w-1 bg-gradient-to-b from-orange-600 to-orange-400"></div>
                            <div x-show="!notification.read" class="absolute inset-0 bg-orange-500/5 pointer-events-none"></div>

                            <!-- Icon Container -->
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center mr-5 shrink-0 relative border"
                                 :class="{
                                    'bg-blue-500/10 border-blue-500/20 text-blue-400 shadow-[0_0_15px_-3px_rgba(59,130,246,0.2)]': notification.category === 'Social',
                                    'bg-emerald-500/10 border-emerald-500/20 text-emerald-400 shadow-[0_0_15px_-3px_rgba(16,185,129,0.2)]': notification.category === 'Billing',
                                    'bg-purple-500/10 border-purple-500/20 text-purple-400 shadow-[0_0_15px_-3px_rgba(168,85,247,0.2)]': notification.category === 'Bookings',
                                    'bg-red-500/10 border-red-500/20 text-red-400 shadow-[0_0_15px_-3px_rgba(239,68,68,0.2)]': notification.category === 'System Alerts',
                                    'bg-amber-500/10 border-amber-500/20 text-amber-400 shadow-[0_0_15px_-3px_rgba(245,158,11,0.2)]': notification.category === 'Promotions',
                                    'bg-stone-800 border-white/10 text-stone-400': !notification.category
                                 }">
                                <span class="material-symbols-outlined" x-text="notification.icon || 'notifications'"></span>
                            </div>

                            <!-- Content -->
                            <div class="flex-1 min-w-0 z-10">
                                <div class="flex items-center gap-2 mb-0.5">
                                    <p class="font-bold text-white text-sm truncate" x-text="notification.data?.title || notification.type"></p>
                                    <span x-show="!notification.read" class="w-2 h-2 rounded-full bg-orange-500 animate-pulse"></span>
                                </div>
                                <p class="text-xs text-stone-400 line-clamp-1 group-hover:text-stone-300 transition-colors" x-text="notification.message"></p>
                            </div>

                            <!-- Meta & Actions -->
                            <div class="flex items-center gap-3 ml-4 z-10">
                                <p class="text-[10px] font-mono text-stone-600 group-hover:text-stone-500 transition-colors" x-text="formatLastSeen(notification.time)"></p>
                                
                                <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity duration-300 translate-x-4 group-hover:translate-x-0">
                                    <template x-if="notification.data && notification.data.link">
                                        <button @click.stop="setView(notification.data.link)" class="p-2 rounded-full bg-white/5 text-stone-300 hover:bg-orange-500 hover:text-white transition-all hover:scale-110" title="View Details">
                                            <span class="material-symbols-outlined text-base">arrow_outward</span>
                                        </button>
                                    </template>
                                    <button :title="notification.read ? 'Mark as unread' : 'Mark as read'" @click.stop="toggleNotificationRead(notification)" 
                                            class="p-2 rounded-full bg-white/5 transition-all hover:scale-110"
                                            :class="notification.read ? 'text-stone-400 hover:text-white hover:bg-white/10' : 'text-orange-400 hover:bg-orange-500/20'">
                                        <span class="material-symbols-outlined text-base" x-text="notification.read ? 'drafts' : 'mark_chat_read'"></span>
                                    </button>
                                </div>
                            </div>
                        </li>
                    </template>

                    <!-- Empty State -->
                    <template x-if="filteredNotifications.length === 0">
                        <li class="flex flex-col items-center justify-center py-20 text-center h-full">
                            <div class="w-24 h-24 rounded-full bg-gradient-to-b from-stone-800 to-black border border-white/5 flex items-center justify-center mb-6 shadow-inner relative overflow-hidden">
                                <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI4IiBoZWlnaHQ9IjgiPjxyZWN0IHdpZHRoPSI4IiBoZWlnaHQ9IjgiIGZpbGw9IiMwMDAiLz48cmVjdCB3aWR0aD0iMSIgaGVpZ2h0PSIxIiBmaWxsPSIjMzMzIi8+PC9zdmc+')] opacity-20"></div>
                                <span class="material-symbols-outlined text-5xl text-stone-700">notifications_off</span>
                            </div>
                            <p class="text-xl font-bold text-white mb-1">All Caught Up</p>
                            <p class="text-sm text-stone-500 max-w-[200px]">No new notifications to display at the moment.</p>
                        </li>
                    </template>
                </ul>
            </div>
        </div>
    </div>
</section>

<!-- Clear All Confirm Modal (Deep Glass Theme) -->
<div x-show="showConfirmClearModal" 
     class="fixed inset-0 bg-black/80 backdrop-blur-md z-50 flex items-center justify-center p-4" 
     x-transition:enter="transition ease-out duration-300"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-200"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     x-cloak>
     
    <div @click.away="showConfirmClearModal = false" 
         class="rounded-[2rem] w-full max-w-md p-8 text-center border border-white/10 shadow-[0_0_50px_-10px_rgba(220,38,38,0.2)] relative overflow-hidden bg-gradient-to-b from-[#1a1a1a] to-black"
         x-show="showConfirmClearModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-90 translate-y-4"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0">
         
        <!-- Modal Background Effect -->
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-full h-1/2 bg-red-900/10 blur-[50px] pointer-events-none"></div>

        <div class="relative z-10">
            <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-red-500/10 to-transparent border border-red-500/20 mb-6 shadow-[inset_0_0_20px_rgba(220,38,38,0.1)]">
                <span class="material-symbols-outlined text-4xl text-red-500 drop-shadow-[0_0_10px_rgba(239,68,68,0.5)]">delete_forever</span>
            </div>
            
            <h3 class="text-2xl font-black text-white mb-2">Clear All Notifications?</h3>
            <p class="text-stone-400 text-sm leading-relaxed px-4">
                This action cannot be undone. All your history will be permanently wiped from the server.
            </p>
            
            <div class="mt-8 flex justify-center gap-4">
                <button @click="showConfirmClearModal = false" class="px-8 py-3 rounded-xl text-sm font-bold bg-stone-900 text-stone-400 border border-white/5 hover:bg-stone-800 hover:text-white transition-all">
                    Cancel
                </button>
                <button @click="clearAllNotifications()" class="px-8 py-3 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-red-600 to-red-500 shadow-lg shadow-red-900/30 hover:scale-[1.02] hover:shadow-red-900/50 transition-all">
                    Yes, Clear All
                </button>
            </div>
        </div>
    </div>
</div>