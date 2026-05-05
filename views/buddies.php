<section x-show="currentView === 'buddies'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="h-full flex flex-col pb-20 relative p-4 md:p-8" x-cloak>

    <!-- Ambient Background -->
    <div class="fixed inset-0 pointer-events-none z-0">
        <div class="absolute top-[10%] left-[20%] w-[500px] h-[500px] bg-purple-900/10 rounded-full blur-[120px] mix-blend-screen"></div>
        <div class="absolute bottom-[20%] right-[10%] w-[600px] h-[600px] bg-orange-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
    </div>

    <template x-if="profile.membershipStatus === 'active'" x-cloak>
        <div class="flex-1 flex flex-col space-y-6 relative z-10 max-w-7xl mx-auto w-full">
            
            <!-- Header & Tabs -->
            <div class="flex flex-col md:flex-row justify-between items-end gap-6 pb-4 border-b border-white/5">
                <div>
                    <h3 class="text-4xl font-black text-white tracking-tight drop-shadow-md">Community</h3>
                    <p class="text-stone-400 font-medium mt-1">Connect, compete, and grow with fellow warriors.</p>
                </div>

                <!-- Glass Tab Switcher -->
                <div class="flex p-1.5 bg-[#0a0a0a]/60 rounded-2xl border border-white/5 backdrop-blur-xl shadow-lg w-full md:w-auto overflow-x-auto">
                    <button @click="buddiesTab = 'find'" 
                        :class="buddiesTab === 'find' ? 'bg-stone-800 text-white shadow-md ring-1 ring-white/10' : 'text-stone-500 hover:text-stone-300 hover:bg-white/5'"
                        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all duration-300 flex items-center gap-2 flex-1 md:flex-none justify-center whitespace-nowrap">
                        <span class="material-symbols-outlined text-[20px]" :class="buddiesTab === 'find' ? 'text-orange-500' : ''">person_search</span>
                        Find Buddies
                    </button>
                    <button @click="buddiesTab = 'my_buddies'" 
                        :class="buddiesTab === 'my_buddies' ? 'bg-stone-800 text-white shadow-md ring-1 ring-white/10' : 'text-stone-500 hover:text-stone-300 hover:bg-white/5'"
                        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all duration-300 flex items-center gap-2 flex-1 md:flex-none justify-center whitespace-nowrap">
                        <span class="material-symbols-outlined text-[20px]" :class="buddiesTab === 'my_buddies' ? 'text-blue-500' : ''">group</span>
                        My Squad
                    </button>
                    <button @click="buddiesTab = 'requests'" 
                        :class="buddiesTab === 'requests' ? 'bg-stone-800 text-white shadow-md ring-1 ring-white/10' : 'text-stone-500 hover:text-stone-300 hover:bg-white/5'"
                        class="px-6 py-2.5 rounded-xl text-sm font-bold transition-all duration-300 relative flex items-center gap-2 flex-1 md:flex-none justify-center whitespace-nowrap">
                        <span class="material-symbols-outlined text-[20px]" :class="buddiesTab === 'requests' ? 'text-green-500' : ''">notifications</span>
                        Requests
                        <span x-show="incomingBuddyRequests.length > 0" x-transition.scale 
                              class="absolute top-2 right-2 h-2.5 w-2.5 bg-orange-500 rounded-full border border-stone-900 animate-pulse"></span>
                    </button>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="flex-1 overflow-y-auto scrollbar-hide min-h-[400px]">
                
                <!-- FIND TAB -->
                <div x-show="buddiesTab === 'find'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-8">
                    
                    <!-- Search Bar -->
                    <div class="relative group max-w-2xl mx-auto">
                        <div class="absolute -inset-1 bg-gradient-to-r from-orange-500/20 to-stone-500/20 rounded-2xl blur opacity-0 group-focus-within:opacity-100 transition duration-500"></div>
                        <div class="relative bg-[#0a0a0a] rounded-2xl border border-white/10 flex items-center shadow-xl">
                            <span class="material-symbols-outlined text-stone-500 pl-4 text-2xl group-focus-within:text-orange-500 transition-colors">search</span>
                            <input type="text" x-model="buddySearchQuery" @input.debounce.300ms="searchUsers()" 
                                placeholder="Search active members by name..." 
                                class="w-full bg-transparent border-none text-white text-base py-4 pl-3 pr-4 placeholder-stone-600 focus:ring-0">
                        </div>
                    </div>

                    <!-- Results Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                        <template x-for="user in buddySearchResults" :key="user.id">
                            <div class="group relative bg-gradient-to-b from-white/[0.03] to-transparent border border-white/5 hover:border-orange-500/30 p-6 rounded-[2rem] flex flex-col items-center text-center transition-all duration-300 hover:-translate-y-1 hover:shadow-[0_10px_40px_-10px_rgba(0,0,0,0.5)] overflow-hidden">
                                
                                <!-- Card Background Glow -->
                                <div class="absolute top-0 inset-x-0 h-32 bg-gradient-to-b from-white/[0.02] to-transparent pointer-events-none"></div>

                                <div class="relative mb-4 group-hover:scale-105 transition-transform duration-500">
                                    <div class="absolute -inset-2 bg-gradient-to-br from-orange-500 to-stone-600 rounded-full blur opacity-0 group-hover:opacity-40 transition duration-500"></div>
                                    <img :src="user.picture || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(user.fullname) + '&background=292524&color=78716c'" 
                                         alt="Avatar" class="relative w-24 h-24 rounded-full object-cover border-4 border-[#151515] shadow-2xl">
                                </div>
                                
                                <h4 class="font-bold text-white text-lg truncate w-full" x-text="user.fullname"></h4>
                                <p class="text-xs font-mono text-stone-500 mb-6 truncate w-full" x-text="user.email"></p>
                                
                                <div class="flex gap-2 w-full mt-auto relative z-10">
                                    <button @click="openUserProfileModalWithId(user.id)" class="flex-1 bg-white/5 hover:bg-white/10 text-stone-300 text-xs font-bold py-3 rounded-xl transition-colors border border-white/5">
                                        View Profile
                                    </button>
                                    <button @click="manageBuddy(user.id, 'request')" class="flex-1 bg-stone-100 hover:bg-white text-black text-xs font-bold py-3 rounded-xl transition-all shadow-[0_0_15px_-5px_rgba(255,255,255,0.3)] hover:shadow-[0_0_20px_-5px_rgba(255,255,255,0.5)] flex items-center justify-center gap-1">
                                        <span class="material-symbols-outlined text-sm">person_add</span> Add
                                    </button>
                                </div>
                            </div>
                        </template>

                        <!-- Empty States -->
                        <template x-if="buddySearchResults.length === 0 && buddySearchQuery">
                            <div class="col-span-full flex flex-col items-center justify-center py-20 text-stone-500 bg-white/[0.02] rounded-3xl border border-white/5 border-dashed">
                                <span class="material-symbols-outlined text-6xl mb-4 text-stone-700">search_off</span>
                                <p class="font-medium">No warriors found matching that name.</p>
                            </div>
                        </template>
                        <template x-if="potentialBuddies.length === 0 && !buddySearchQuery">
                            <div class="col-span-full flex flex-col items-center justify-center py-20 text-stone-500 bg-white/[0.02] rounded-3xl border border-white/5 border-dashed">
                                <span class="material-symbols-outlined text-6xl mb-4 text-stone-700">diversity_2</span>
                                <p class="font-medium">Use the search bar above to find new workout partners.</p>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- MY BUDDIES TAB -->
                <div x-show="buddiesTab === 'my_buddies'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0">
                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <template x-if="buddies.length === 0">
                            <div class="col-span-full flex flex-col items-center justify-center py-32 text-stone-500">
                                <div class="w-20 h-20 bg-stone-800/50 rounded-full flex items-center justify-center mb-6 border border-white/5">
                                    <span class="material-symbols-outlined text-4xl text-stone-600">group_add</span>
                                </div>
                                <h4 class="text-2xl font-bold text-white mb-2">Build Your Squad</h4>
                                <p class="text-sm text-stone-400 max-w-sm text-center">Training is better together. Head to the "Find" tab to connect with others!</p>
                            </div>
                        </template>

                        <template x-for="buddy in buddies" :key="buddy.id">
                            <div class="bg-[#0a0a0a]/60 backdrop-blur-md border border-white/5 p-4 rounded-2xl flex items-center gap-4 transition-all hover:bg-stone-900/80 hover:border-white/10 group shadow-lg">
                                <div class="relative cursor-pointer" @click="openUserProfileModalWithId(buddy.id)">
                                    <img :src="buddy.avatar" class="w-16 h-16 rounded-2xl object-cover border border-white/10 shadow-md">
                                    <div class="absolute -bottom-1 -right-1 p-0.5 bg-[#0a0a0a] rounded-full">
                                        <span x-show="isOnline(buddy.lastSeen)" class="block w-3 h-3 bg-emerald-500 rounded-full border border-[#0a0a0a] shadow-[0_0_8px_rgba(16,185,129,0.6)]"></span>
                                        <span x-show="!isOnline(buddy.lastSeen)" class="block w-3 h-3 bg-stone-600 rounded-full border border-[#0a0a0a]"></span>
                                    </div>
                                </div>
                                <div class="flex-grow min-w-0">
                                    <h4 class="font-bold text-white truncate text-lg cursor-pointer hover:text-blue-400 transition-colors" x-text="buddy.fullname" @click="openUserProfileModalWithId(buddy.id)"></h4>
                                    <div class="flex items-center gap-1.5 mt-1" x-show="isOnline(buddy.lastSeen)">
                                        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span> 
                                        <span class="text-xs text-emerald-400 font-medium tracking-wide uppercase">Online</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-1" x-show="!isOnline(buddy.lastSeen)">
                                        <span class="text-xs text-stone-500 font-medium">Last seen recently</span>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button class="w-8 h-8 rounded-lg bg-white/5 hover:bg-blue-500/20 text-stone-400 hover:text-blue-400 transition-colors flex items-center justify-center" title="Message">
                                        <span class="material-symbols-outlined text-lg">chat_bubble</span>
                                    </button>
                                    <button @click="manageBuddy(buddy.id, 'remove')" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-red-500/20 text-stone-400 hover:text-red-400 transition-colors flex items-center justify-center" title="Remove Buddy">
                                        <span class="material-symbols-outlined text-lg">person_remove</span>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- REQUESTS TAB -->
                <div x-show="buddiesTab === 'requests'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="max-w-4xl mx-auto space-y-10">
                    
                    <!-- Incoming -->
                    <div class="space-y-6">
                        <div class="flex items-center gap-3 pb-2 border-b border-white/5">
                            <span class="w-8 h-8 rounded-lg bg-green-500/10 flex items-center justify-center text-green-500">
                                <span class="material-symbols-outlined text-lg">move_to_inbox</span>
                            </span>
                            <h4 class="font-bold text-white text-lg">Incoming Requests</h4>
                            <span class="px-2 py-0.5 rounded-md bg-stone-800 text-stone-400 text-xs font-bold" x-text="incomingBuddyRequests.length"></span>
                        </div>
                        
                        <template x-if="incomingBuddyRequests.length === 0">
                            <div class="p-10 border-2 border-dashed border-stone-800/50 rounded-3xl text-center bg-black/20">
                                <p class="text-stone-500 font-medium">No pending incoming requests.</p>
                            </div>
                        </template>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <template x-for="req in incomingBuddyRequests" :key="req.id">
                                <div class="bg-gradient-to-br from-stone-900 to-black border border-white/10 p-5 rounded-3xl flex flex-col sm:flex-row items-center sm:items-start gap-5 shadow-xl relative overflow-hidden">
                                    <!-- Glow strip -->
                                    <div class="absolute left-0 top-0 bottom-0 w-1 bg-green-500"></div>
                                    
                                    <img :src="req.picture || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(req.fullname)" class="w-16 h-16 rounded-2xl object-cover border border-white/10 shadow-lg">
                                    <div class="flex-grow text-center sm:text-left">
                                        <p class="font-bold text-white text-lg leading-tight" x-text="req.fullname"></p>
                                        <p class="text-xs text-green-400 font-medium uppercase tracking-wider mb-4 mt-1">Request Received</p>
                                        <div class="flex gap-3 justify-center sm:justify-start">
                                            <button @click="manageBuddy(req.id, 'accept')" class="flex-1 px-4 py-2 bg-green-600 hover:bg-green-500 text-white text-xs font-bold rounded-xl transition-all shadow-[0_0_15px_-5px_rgba(22,163,74,0.4)] flex items-center justify-center gap-1">
                                                <span class="material-symbols-outlined text-sm">check</span> Accept
                                            </button>
                                            <button @click="manageBuddy(req.id, 'decline')" class="px-4 py-2 bg-stone-800 hover:bg-stone-700 text-stone-300 text-xs font-bold rounded-xl transition-colors">
                                                Ignore
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Outgoing -->
                    <div class="space-y-6">
                        <div class="flex items-center gap-3 pb-2 border-b border-white/5">
                            <span class="w-8 h-8 rounded-lg bg-stone-800 flex items-center justify-center text-stone-400">
                                <span class="material-symbols-outlined text-lg">outbox</span>
                            </span>
                            <h4 class="font-bold text-stone-400 text-lg">Sent Requests</h4>
                        </div>

                        <template x-if="outgoingBuddyRequests.length === 0">
                            <p class="text-sm text-stone-600 italic">No pending sent requests.</p>
                        </template>

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            <template x-for="req in outgoingBuddyRequests" :key="req.id">
                                <div class="bg-[#0a0a0a] border border-stone-800 p-3 rounded-2xl flex items-center gap-3 opacity-60 hover:opacity-100 transition-opacity">
                                    <img :src="req.picture || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(req.fullname)" class="w-10 h-10 rounded-full object-cover grayscale">
                                    <div class="flex-grow min-w-0">
                                        <p class="font-bold text-stone-300 text-sm truncate" x-text="req.fullname"></p>
                                        <p class="text-[10px] text-stone-500 font-medium">Waiting for approval...</p>
                                    </div>
                                    <button @click="manageBuddy(req.id, 'decline')" class="w-8 h-8 rounded-full bg-stone-900 hover:bg-red-900/30 text-stone-500 hover:text-red-400 flex items-center justify-center transition-colors" title="Cancel Request">
                                        <span class="material-symbols-outlined text-base">close</span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </template>
</section>