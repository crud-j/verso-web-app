<section x-show="currentView==='chat' && profile.membershipStatus === 'active'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="flex-1 p-4 md:p-8 flex flex-col md:flex-row gap-4 md:gap-6 h-[calc(100vh-8rem)] max-h-[calc(100vh-8rem)] overflow-hidden min-h-0 relative" x-cloak>

    <!-- Ambient Background -->
    <div class="fixed inset-0 pointer-events-none z-0">
        <div class="absolute top-[20%] left-[10%] w-[500px] h-[500px] bg-orange-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
        <div class="absolute bottom-[20%] right-[10%] w-[600px] h-[600px] bg-blue-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
    </div>
    
    <!-- Sidebar / User List -->
    <div class="w-full md:w-80 lg:w-96 flex-shrink-0 bg-[#0a0a0a]/60 backdrop-blur-xl rounded-[2rem] flex flex-col h-full max-h-full min-h-0 border border-white/10 shadow-[0_8px_32px_0_rgba(0,0,0,0.5)] relative overflow-hidden z-10" 
         x-show="!selectedChatUser || window.innerWidth >= 768"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-x-4"
         x-transition:enter-end="opacity-100 translate-x-0">
        
        <div class="p-6 pb-4 flex-shrink-0 border-b border-white/5 bg-white/[0.02]"> 
            <div class="flex items-center justify-between mb-6">
                <h3 class="text-3xl font-black text-white tracking-tight">Messages</h3>
                <button @click="clearSelectedChat()" class="p-2.5 rounded-full bg-stone-900 border border-white/5 hover:bg-white/10 text-stone-400 hover:text-white transition-all shadow-sm" :disabled="!selectedChatUser" title="New Message">
                    <span class="material-symbols-outlined text-[20px]">edit_square</span>
                </button>
            </div>
            
            <div class="relative group">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-stone-500 group-focus-within:text-orange-500 transition-colors">search</span>
                <input type="text" placeholder="Search friends..." 
                    class="w-full bg-[#151515] border border-white/5 rounded-2xl pl-12 pr-4 py-3.5 text-sm text-white placeholder-stone-600 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 focus:bg-black transition-all duration-300" 
                    x-model="chatSearchQuery" @input="filterChatUsers"/>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto overscroll-contain px-3 py-3 space-y-2 scrollbar-hide min-h-0"> 
            <template x-for="user in filteredChatUsers" :key="user.id">
                <div class="group flex items-center gap-4 p-3.5 rounded-2xl transition-all duration-300 cursor-pointer border border-transparent relative overflow-hidden"
                    :class="selectedChatUser && selectedChatUser.id === user.id ? 'bg-gradient-to-r from-orange-500/10 to-transparent border-orange-500/20' : 'hover:bg-white/5 hover:border-white/5'"
                    @click="selectChatUser(user)">
                    
                    <!-- Active Indicator Strip -->
                    <div x-show="selectedChatUser && selectedChatUser.id === user.id" class="absolute left-0 top-3 bottom-3 w-1 bg-orange-500 rounded-r-full"></div>

                    <div class="relative flex-shrink-0">
                        <img :alt="user.name" :src="user.avatar" class="w-12 h-12 rounded-full object-cover ring-2 ring-[#1a1a1a] group-hover:ring-white/10 transition-all"/>
                        <template x-if="isOnline(user.lastSeen)">
                            <span class="absolute bottom-0.5 right-0.5 block h-3 w-3 rounded-full bg-emerald-500 ring-2 ring-[#0a0a0a] shadow-lg"></span>
                        </template>
                    </div>

                    <div class="flex-1 min-w-0">
                        <div class="flex justify-between items-baseline mb-0.5">
                            <h5 class="font-bold text-white truncate text-sm group-hover:text-orange-100 transition-colors" x-text="user.name"></h5>
                            <span class="text-[10px] text-stone-500 font-medium" x-text="formatLastSeen(user.lastSeen)"></span>
                        </div>
                        <p class="text-xs text-stone-400 truncate group-hover:text-stone-300 transition-colors font-medium" x-text="user.lastMessage || 'Start a conversation...'"></p>
                    </div>

                    <template x-if="unreadMessagesCount[user.id] > 0">
                        <div class="flex-shrink-0">
                            <span class="flex items-center justify-center min-w-[20px] h-5 px-1.5 text-[10px] font-bold text-white bg-orange-500 rounded-full shadow-[0_0_10px_rgba(249,115,22,0.4)]" x-text="unreadMessagesCount[user.id]"></span>
                        </div>
                    </template>
                </div>
            </template>

            <template x-if="filteredChatUsers.length === 0">
                <div class="flex flex-col items-center justify-center py-12 text-stone-500">
                    <span class="material-symbols-outlined text-4xl mb-2 opacity-30">person_search</span>
                    <p class="text-xs font-bold uppercase tracking-wider opacity-50">No users found</p>
                </div>
            </template>
        </div>
    </div>

    <!-- Active Chat Area -->
    <main class="flex-1 flex flex-col h-full max-h-full bg-[#0a0a0a]/80 backdrop-blur-[60px] rounded-[2rem] overflow-hidden relative border border-white/10 shadow-2xl min-h-0 z-10" 
          x-show="selectedChatUser" 
          x-transition:enter="transition ease-out duration-300" 
          x-transition:enter-start="opacity-0 translate-x-10" 
          x-transition:enter-end="opacity-100 translate-x-0">
        
        <template x-if="selectedChatUser">
            <div class="flex-1 flex flex-col h-full relative min-h-0"> 
                
                <!-- Chat Header -->
                <div class="flex-shrink-0 p-4 px-6 border-b border-white/5 flex items-center justify-between z-20 bg-[#0a0a0a]/90 backdrop-blur-xl">
                    <div class="flex items-center gap-4">
                        <button class="md:hidden p-2 rounded-full bg-stone-900 border border-white/5 text-stone-400 hover:text-white" @click="clearSelectedChat()">
                            <span class="material-symbols-outlined text-lg">arrow_back</span>
                        </button>
                        
                        <div class="relative cursor-pointer" @click="viewUserProfile(selectedChatUser)">
                            <img :alt="selectedChatUser.name" :src="selectedChatUser.avatar" class="w-11 h-11 rounded-full object-cover border border-white/10"/>
                            <template x-if="isOnline(selectedChatUser.lastSeen)">
                                <span class="absolute bottom-0 right-0 h-2.5 w-2.5 bg-emerald-500 rounded-full ring-2 ring-[#0a0a0a] shadow-[0_0_8px_rgba(16,185,129,0.5)]"></span>
                            </template>
                        </div>
                        
                        <div class="cursor-pointer" @click="viewUserProfile(selectedChatUser)">
                            <div class="flex items-center gap-2">
                                <h3 class="font-bold text-white leading-tight text-lg" x-text="selectedChatUser.name"></h3>
                                <template x-if="selectedChatUser.role === 'trainer'">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] uppercase tracking-wide bg-blue-500/20 text-blue-300 border border-blue-400/30">Trainer</span>
                                </template>
                            </div>
                            <div class="flex items-center gap-2 h-4">
                                <template x-if="isTyping && typingUser && typingUser.id === selectedChatUser.id">
                                    <p class="text-xs text-orange-400 animate-pulse font-bold tracking-wide">typing...</p>
                                </template>
                                <template x-if="!(isTyping && typingUser && typingUser.id === selectedChatUser.id)">
                                    <p class="text-xs text-stone-500 font-medium" x-text="isOnline(selectedChatUser.lastSeen) ? 'Active now' : 'Last seen ' + formatLastSeen(selectedChatUser.lastSeen)"></p>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <!-- Action Menu -->
                        <div class="relative group" x-data="{ open: false }">
                            <button @click="open = !open" @click.away="open = false" class="p-2.5 text-stone-400 hover:text-white hover:bg-white/10 rounded-full transition-all">
                                <span class="material-symbols-outlined">more_vert</span>
                            </button>
                            <div x-show="open" x-transition.origin.top.right class="absolute right-0 mt-2 w-52 bg-[#151515] border border-white/10 rounded-2xl shadow-[0_10px_40px_-10px_rgba(0,0,0,0.8)] overflow-hidden z-50">
                                <button class="w-full text-left px-5 py-3.5 text-sm text-stone-300 hover:bg-white/5 hover:text-white flex items-center gap-3 transition-colors border-b border-white/5" @click="viewUserProfile(selectedChatUser)">
                                    <span class="material-symbols-outlined text-[18px] text-stone-500">person</span> View Profile
                                </button>
                                <button class="w-full text-left px-5 py-3.5 text-sm text-red-400 hover:bg-red-900/20 flex items-center gap-3 transition-colors" @click="blockUser(selectedChatUser)">
                                    <span class="material-symbols-outlined text-[18px]">block</span> Block User
                                </button>
                                <button class="w-full text-left px-5 py-3.5 text-sm text-amber-400 hover:bg-amber-900/20 flex items-center gap-3 transition-colors" @click="reportUser(selectedChatUser)">
                                    <span class="material-symbols-outlined text-[18px]">flag</span> Report
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Messages Area -->
                 <div class="flex-1 p-4 md:p-6 space-y-6 overflow-y-auto overscroll-contain scrollbar-hide bg-cover bg-center min-h-0 relative" 
                     x-ref="chatMessages">
                    <!-- Subtle Grid Pattern -->
                    <div class="absolute inset-0 opacity-[0.03]" style="background-image: radial-gradient(#ffffff 1px, transparent 1px); background-size: 24px 24px;"></div>
                    
                    <div x-show="isCheckingChat" class="flex justify-center py-8 relative z-10">
                        <div class="w-8 h-8 border-2 border-t-orange-500 border-white/10 rounded-full animate-spin"></div>
                    </div>

                    <template x-if="getMessagesForUser(selectedChatUser.id).length === 0 && !isCheckingChat">
                        <div class="flex flex-col items-center justify-center h-full text-stone-500 opacity-60 relative z-10">
                            <div class="w-24 h-24 bg-gradient-to-br from-stone-800 to-black rounded-[2.5rem] flex items-center justify-center mb-6 border border-white/5 shadow-inner">
                                <span class="material-symbols-outlined text-5xl text-stone-600">waving_hand</span>
                            </div>
                            <p class="text-white font-bold text-lg">No messages yet</p>
                            <p class="text-xs text-stone-500 mt-1">Break the ice with <span x-text="selectedChatUser.firstName" class="text-orange-400"></span>!</p>
                        </div>
                    </template>

                    <template x-for="(msg, index) in getMessagesForUser(selectedChatUser.id)" :key="index">
                        <div class="group flex gap-4 relative z-10 animate-fadeIn" :class="msg.isSentByCurrentUser ? 'flex-row-reverse' : 'flex-row'">
                            <div class="flex-shrink-0 w-8 h-8 self-end mb-1 opacity-0 transition-opacity duration-300" 
                                 :class="!msg.isSentByCurrentUser ? 'opacity-100' : 'hidden'">
                                <img :src="msg.senderAvatar" class="w-full h-full rounded-full object-cover border border-white/10"/>
                            </div>

                            <div class="max-w-[75%] flex flex-col" :class="msg.isSentByCurrentUser ? 'items-end' : 'items-start'">
                                <div class="px-5 py-3 shadow-lg text-[15px] relative transition-all duration-200"
                                     :class="msg.isSentByCurrentUser 
                                        ? 'bg-gradient-to-br from-orange-600 to-amber-600 text-white rounded-[1.5rem] rounded-tr-sm shadow-orange-900/20' 
                                        : 'bg-[#1a1a1a] border border-white/10 text-stone-200 rounded-[1.5rem] rounded-tl-sm backdrop-blur-sm'">
                                    <p class="leading-relaxed whitespace-pre-wrap font-light" x-text="msg.text"></p>
                                </div>
                                
                                <div class="flex items-center gap-1.5 mt-1.5 px-2">
                                    <span class="text-[10px] font-medium text-stone-600" x-text="msg.time"></span>
                                    <template x-if="msg.isSentByCurrentUser">
                                        <span class="material-symbols-outlined text-[14px]" 
                                              :class="msg.isRead ? 'text-blue-400' : 'text-stone-600'"
                                              x-text="msg.isRead ? 'done_all' : 'check'">
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Input Area (Floating) -->
                <div class="p-4 md:p-6 pt-2 z-20 flex-shrink-0 relative"> 
                    <div class="bg-[#151515]/90 border border-white/10 rounded-full p-2 pl-6 flex items-center gap-3 shadow-[0_0_30px_-5px_rgba(0,0,0,0.5)] backdrop-blur-xl group focus-within:border-orange-500/30 focus-within:ring-1 focus-within:ring-orange-500/20 transition-all duration-300">
                        <input type="text" 
                            placeholder="Type a message..." 
                            class="flex-1 bg-transparent border-none text-white placeholder-stone-500 focus:ring-0 text-base py-3 font-medium" 
                            x-model="newMessageText" 
                            @keydown.enter.prevent="sendMessage" 
                            @input="userTyping()"/>
                        
                        <button class="w-12 h-12 rounded-full flex items-center justify-center transition-all duration-300 transform shadow-md"
                                :class="newMessageText.trim() 
                                    ? 'bg-gradient-to-r from-orange-600 to-amber-600 text-white rotate-0 scale-100 hover:shadow-orange-500/30' 
                                    : 'bg-stone-800 text-stone-600 -rotate-90 scale-90 cursor-not-allowed border border-white/5'"
                                @click="sendMessage" 
                                :disabled="!newMessageText.trim()">
                            <span class="material-symbols-outlined text-[22px] ml-0.5">send</span>
                        </button>
                    </div>
                </div>

            </div>
        </template>
    </main>

    <!-- Default Empty State (No Chat Selected) -->
    <main class="hidden md:flex flex-1 flex-col h-full max-h-full min-h-0 bg-[#0a0a0a]/60 backdrop-blur-[60px] rounded-[2rem] items-center justify-center relative overflow-hidden border border-white/10 shadow-2xl z-10" x-show="!selectedChatUser">
        <!-- Inner glow -->
        <div class="absolute inset-0 bg-gradient-to-br from-orange-500/5 to-transparent pointer-events-none"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-96 h-96 bg-orange-600/10 rounded-full blur-[100px] pointer-events-none"></div>

        <div class="relative z-10 text-center p-10 max-w-md">
            <div class="w-28 h-28 bg-gradient-to-br from-stone-800 to-black rounded-[2.5rem] flex items-center justify-center mx-auto mb-8 shadow-2xl border border-white/5 rotate-3 hover:rotate-6 transition-transform duration-700 group">
                <span class="material-symbols-outlined text-6xl text-stone-600 group-hover:text-orange-500 transition-colors drop-shadow-md">forum</span>
            </div>
            
            <h2 class="text-4xl font-black text-white mb-4 tracking-tight">Verso Chat</h2>
            <p class="text-stone-400 mb-10 leading-relaxed font-medium">
                Select a conversation from the sidebar to start chatting with your buddies.
            </p>
            
            <div class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-white/5 border border-white/5 text-stone-500 text-xs font-bold uppercase tracking-widest">
                <span class="material-symbols-outlined text-base">lock</span>
                End-to-End Encrypted
            </div>
        </div>
    </main>

</section>