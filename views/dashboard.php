<section x-show="currentView==='dashboard'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="customer-dashboard-grid grid grid-cols-1 xl:grid-cols-3 gap-6 pb-20" x-cloak>

    <div class="xl:col-span-2 space-y-6">
        
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="group relative bg-stone-900/60 backdrop-blur-xl border border-white/5 p-5 rounded-3xl overflow-hidden hover:bg-stone-900/80 transition-all">
                <div class="absolute top-0 right-0 w-24 h-24 bg-orange-500/10 blur-3xl rounded-full -mr-10 -mt-10 pointer-events-none"></div>
                <div class="relative z-10 flex flex-col items-center">
                    <div class="relative w-20 h-20 mb-3">
                        <svg class="w-full h-full transform -rotate-90 drop-shadow-lg" viewBox="0 0 100 100">
                            <circle class="text-stone-800" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-width="10"></circle>
                            <circle class="text-orange-500 transition-all duration-1000 ease-out" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-dasharray="264" 
                                    :stroke-dashoffset="264 * (1 - dashboardStats.monthlyProgress)" 
                                    stroke-linecap="round" stroke-width="10"></circle>
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-lg font-bold text-white" x-text="dashboardStats.monthlyWorkouts"></span>
                            
                            <template x-if="dashboardStats.monthlyCycles > 0">
                                <span class="absolute -bottom-2 bg-orange-500 text-black text-[9px] font-black px-1.5 py-0.5 rounded-full border border-stone-900" 
                                      x-text="'x' + dashboardStats.monthlyCycles"></span>
                            </template>
                        </div>
                    </div>
                    <div class="text-center">
                        <p class="text-sm font-bold text-stone-200">Workouts</p>
                        <div class="flex items-center justify-center gap-1 mt-1">
                             <p class="text-[10px] text-stone-500 uppercase tracking-widest font-semibold">Monthly</p>
                             <template x-if="dashboardStats.monthlyCycles > 0">
                                <span class="material-symbols-outlined text-[10px] text-green-500">verified</span>
                             </template>
                        </div>
                    </div>
                </div>
            </div>

            <div class="group relative bg-stone-900/60 backdrop-blur-xl border border-white/5 p-5 rounded-3xl overflow-hidden hover:bg-stone-900/80 transition-all">
                <div class="absolute top-0 right-0 w-24 h-24 bg-blue-500/10 blur-3xl rounded-full -mr-10 -mt-10 pointer-events-none"></div>
                <div class="relative z-10 flex flex-col items-center">
                    <div class="relative w-20 h-20 mb-3">
                        <svg class="w-full h-full transform -rotate-90 drop-shadow-lg" viewBox="0 0 100 100">
                            <circle class="text-stone-800" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-width="10"></circle>
                            <circle class="text-blue-500 transition-all duration-1000 ease-out" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-dasharray="264" 
                                    :stroke-dashoffset="264 * (1 - dashboardStats.weeklyProgress)" 
                                    stroke-linecap="round" stroke-width="10"></circle>
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-lg font-bold text-white" x-text="dashboardStats.goalsAchieved"></span>
                             <template x-if="dashboardStats.weeklyCycles > 0">
                                <span class="absolute -bottom-2 bg-blue-500 text-white text-[9px] font-black px-1.5 py-0.5 rounded-full border border-stone-900" 
                                      x-text="'Goal Met'"></span>
                            </template>
                        </div>
                    </div>
                    <div class="text-center">
                        <p class="text-sm font-bold text-stone-200">This Week</p>
                        <p class="text-[10px] text-stone-500 uppercase tracking-widest font-semibold mt-1">Consistency</p>
                    </div>
                </div>
            </div>

            <div class="group relative bg-stone-900/60 backdrop-blur-xl border border-white/5 p-5 rounded-3xl overflow-hidden hover:bg-stone-900/80 transition-all">
                <div class="absolute top-0 right-0 w-24 h-24 bg-emerald-500/10 blur-3xl rounded-full -mr-10 -mt-10 pointer-events-none"></div>
                <div class="relative z-10 flex flex-col items-center">
                    <div class="relative w-20 h-20 mb-3">
                        <svg class="w-full h-full transform -rotate-90 drop-shadow-lg" viewBox="0 0 100 100">
                            <circle class="text-stone-800" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-width="10"></circle>
                            <circle class="text-emerald-500 transition-all duration-1000 ease-out" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-dasharray="264" :stroke-dashoffset="264 * (1 - dashboardStats.activityLevel / 100)" stroke-linecap="round" stroke-width="10"></circle>
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-lg font-bold text-white" x-text="dashboardStats.activityLevel + '%'"></span>
                        </div>
                    </div>
                    <div class="text-center">
                        <p class="text-sm font-bold text-stone-200">Efficiency</p>
                        <p class="text-[10px] text-stone-500 uppercase tracking-widest font-semibold mt-1">On Track</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-stone-900/40 backdrop-blur-xl border border-white/5 rounded-3xl p-6 md:p-8 relative">
            <div class="flex justify-between items-center mb-8">
                <div>
                    <h3 class="text-xl font-bold text-white tracking-tight">Up Next</h3>
                    <p class="text-sm text-stone-500">Your scheduled sessions</p>
                </div>
                <button @click="setView('booking')" class="bg-white text-black hover:bg-stone-200 px-4 py-2 rounded-xl text-xs font-bold transition-colors active:scale-95">
                    + Book Workout
                </button>
            </div>

            <div class="space-y-0 relative">
                <div class="absolute left-[2.25rem] top-4 bottom-4 w-px bg-stone-800/50 -z-10"></div>

                <template x-for="(item, index) in dashboardSchedule" :key="item.source + '-' + item.id">
                    <div class="relative group flex items-start gap-4 mb-6 last:mb-0">
                        <div :class="item.colorBg" class="w-10 h-10 rounded-full flex items-center justify-center border-4 border-stone-950 z-10 shrink-0">
                            <span class="material-symbols-outlined" :class="item.colorText" style="font-size: 18px;" x-text="item.icon"></span>
                        </div>
                        
                            <div class="flex-1 bg-stone-900/60 border border-white/5 hover:border-white/10 p-4 rounded-2xl transition-all duration-300 group-hover:bg-stone-800/60 cursor-pointer"
                                @click="['confirmed','scheduled','pending','pending confirmation','paid'].includes(item.statusKey) ? openGoalConfirmModal(item) : null">
                            <div class="flex justify-between items-start">
                                <div>
                                    <h4 class="font-bold text-stone-200 text-sm" x-text="item.title"></h4>
                                    <div class="flex items-center gap-2 mt-1">
                                        <span class="text-xs text-stone-500 bg-stone-800 px-2 py-0.5 rounded-md border border-stone-700/50" x-text="item.datetime"></span>
                                    </div>
                                </div>
                                <div class="shrink-0">
                                    <span x-show="item.statusKey === 'pending' || item.statusKey === 'pending confirmation'" class="text-[10px] font-bold bg-yellow-500/10 text-yellow-500 px-2 py-1 rounded-full border border-yellow-500/20" x-text="item.status">
                                    </span>
                                    <button x-show="['confirmed','scheduled','paid'].includes(item.statusKey)" class="text-stone-500 hover:text-green-400 transition-colors p-1 rounded-full hover:bg-white/5">
                                        <span class="material-symbols-outlined text-xl">check_circle</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <template x-if="dashboardSchedule.length === 0">
                    <div class="flex flex-col items-center justify-center py-12 text-stone-500 border border-dashed border-stone-800 rounded-2xl bg-stone-900/20">
                        <span class="material-symbols-outlined text-3xl mb-2 opacity-50">event_available</span>
                        <p class="text-sm">No workouts scheduled.</p>
                    </div>
                </template>
            </div>
        </div>

        <div class="bg-stone-900/40 backdrop-blur-xl border border-white/5 rounded-3xl p-6 md:p-8 relative">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h3 class="text-xl font-bold text-white tracking-tight flex items-center gap-2">
                        History
                        <span class="bg-green-500/10 text-green-500 text-[10px] px-2 py-0.5 rounded-full border border-green-500/20">Completed</span>
                    </h3>
                </div>
                <button @click="setView('schedule')" class="text-xs font-bold text-stone-500 hover:text-white transition-colors">View All</button>
            </div>

            <div class="space-y-3">
                <template x-for="item in completedWorkouts" :key="item.source + '-' + item.id">
                    <div class="flex items-center p-4 rounded-2xl bg-stone-900/30 border border-white/5 hover:border-green-500/20 transition-all duration-300">
                        <div class="w-10 h-10 rounded-full bg-green-500/10 flex items-center justify-center mr-4 border border-green-500/20">
                            <span class="material-symbols-outlined text-green-500 text-lg">task_alt</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-stone-200 text-sm" x-text="item.title"></p>
                            <p class="text-xs text-stone-500" x-text="`Finished on ${new Date(item.date).toLocaleDateString()}`"></p>
                        </div>
                    </div>
                </template>
                <template x-if="completedWorkouts.length === 0">
                    <p class="text-sm text-stone-500 text-center py-4 italic">No history yet. Time to get moving!</p>
                </template>
            </div>
        </div>

    </div>

    <div class="space-y-6">
        
        <div class="relative bg-gradient-to-br from-orange-600 to-red-700 rounded-3xl p-6 text-white shadow-xl shadow-orange-900/20 overflow-hidden group">
            <div class="absolute inset-0 opacity-20" style="background-image: url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0IiBoZWlnaHQ9IjQiPgo8cmVjdCB3aWR0aD0iNCIgaGVpZ2h0PSI0IiBmaWxsPSIjZmZmIiBmaWxsLW9wYWNpdHk9IjAuMSIvPgo8L3N2Zz4=');"></div>
            <div class="absolute -bottom-10 -right-10 w-40 h-40 bg-white/20 blur-3xl rounded-full group-hover:scale-150 transition-transform duration-700"></div>
            
            <div class="relative z-10 flex justify-between items-start">
                <div>
                    <p class="text-orange-100 text-xs font-bold uppercase tracking-wider mb-1">Current Streak</p>
                    <div class="flex items-baseline gap-1">
                        <span class="text-5xl font-black tracking-tighter" x-text="dashboardStats.streak"></span>
                        <span class="text-lg font-medium text-orange-200">Days</span>
                    </div>
                </div>
                <div class="bg-white/20 p-2.5 rounded-full backdrop-blur-md shadow-inner">
                    <span class="material-symbols-outlined text-2xl text-white">local_fire_department</span>
                </div>
            </div>
            
            <p class="relative z-10 mt-6 text-sm text-orange-100 font-medium" x-text="dashboardStats.streak > 0 ? 'You are on fire! Keep it up.' : 'Complete a workout today to start.'"></p>
        </div>

        <div class="bg-stone-900/60 backdrop-blur-xl border border-white/5 rounded-3xl p-6 shadow-lg">
            <div class="flex bg-stone-950/50 p-1 rounded-xl mb-6">
                <button @click="goalView = 'daily'" 
                    class="flex-1 py-1.5 text-xs font-bold rounded-lg transition-all duration-300"
                    :class="goalView === 'daily' ? 'bg-stone-800 text-white shadow-md' : 'text-stone-500 hover:text-stone-300'">
                    Daily
                </button>
                <button @click="goalView = 'weekly'" 
                    class="flex-1 py-1.5 text-xs font-bold rounded-lg transition-all duration-300"
                    :class="goalView === 'weekly' ? 'bg-stone-800 text-white shadow-md' : 'text-stone-500 hover:text-stone-300'">
                    Weekly
                </button>
            </div>

            <div class="flex flex-col items-center">
                <div class="relative w-40 h-40 mb-4">
                    <svg class="w-full h-full transform -rotate-90" viewBox="0 0 100 100">
                        <circle class="text-stone-800" cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-width="12"></circle>
                        <circle class="transition-all duration-1000 ease-out drop-shadow-[0_0_10px_rgba(255,255,255,0.1)]" 
                            :class="goalView === 'daily' ? 'text-purple-500' : 'text-blue-500'"
                            cx="50" cy="50" fill="transparent" r="42" stroke="currentColor" stroke-dasharray="264" 
                            :stroke-dashoffset="264 * (1 - (goalView === 'daily' ? dashboardStats.dailyProgress : dashboardStats.weeklyProgress))" 
                            stroke-linecap="round" stroke-width="12"></circle>
                    </svg>
                    <div class="absolute inset-0 flex flex-col items-center justify-center">
                        <span class="text-4xl font-black text-white" 
                              x-text="goalView === 'daily' ? dashboardStats.dailyWorkouts : dashboardStats.weeklyWorkouts"></span>
                        <span class="text-[10px] uppercase font-bold text-stone-500 mt-1">Sessions</span>
                    </div>
                </div>
                <p class="text-center text-xs text-stone-400 px-4 leading-relaxed" 
                   x-text="goalView === 'daily' ? dashboardStats.dailyGoalText : dashboardStats.weeklyGoalText"></p>
            </div>
        </div>

        <div class="bg-stone-900/60 backdrop-blur-xl border border-white/5 rounded-3xl p-6">
            <div class="flex justify-between items-center mb-4">
                <h4 class="text-sm font-bold text-stone-300 uppercase tracking-wider">Active Now</h4>
                <a href="#" @click.prevent="setView('buddies')" class="text-xs text-orange-500 hover:text-orange-400 transition-colors">See all</a>
            </div>
            <div class="space-y-3">
                <template x-for="buddy in activeBuddies.slice(0, 3)" :key="buddy.id">
                    <div class="flex items-center gap-3 group cursor-pointer p-2 rounded-xl hover:bg-white/5 transition-colors" @click="openUserProfileModalWithId(buddy.id)">
                        <div class="relative">
                            <img :src="buddy.picture || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(buddy.fullname)" class="w-10 h-10 rounded-full object-cover border-2 border-stone-800 group-hover:border-stone-600 transition-colors">
                            <span class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-green-500 rounded-full border-2 border-stone-900"></span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-stone-200 truncate group-hover:text-white transition-colors" x-text="buddy.fullname"></p>
                            <p class="text-[10px] text-stone-500 truncate">Online</p>
                        </div>
                    </div>
                </template>
                <template x-if="activeBuddies.length === 0">
                    <p class="text-xs text-stone-500 text-center py-2">No buddies online.</p>
                </template>
            </div>
        </div>

        <div class="bg-stone-900/60 backdrop-blur-xl border border-white/5 rounded-3xl p-6">
            <div class="flex justify-between items-center mb-4">
                <h4 class="text-sm font-bold text-stone-300 uppercase tracking-wider">Wallet</h4>
                <button @click="setView('last_transaction')" class="text-xs text-stone-500 hover:text-white transition-colors">History</button>
            </div>
            
            <div class="space-y-3">
                <template x-for="transaction in payments.slice(0, 3)" :key="transaction.id">
                    <div class="flex justify-between items-center p-3 rounded-xl bg-stone-950/30 border border-white/5 hover:border-white/10 transition-colors">
                        <div>
                            <p class="text-xs font-bold text-stone-200" x-text="transaction.plan"></p>
                            <p class="text-[10px] text-stone-500" x-text="new Date(transaction.created_at).toLocaleDateString()"></p>
                        </div>
                        <span class="text-xs font-bold text-emerald-400 font-mono tracking-tight" x-text="'₱' + parseFloat(transaction.amount).toFixed(2)"></span>
                    </div>
                </template>
                <template x-if="payments.length === 0">
                    <p class="text-xs text-stone-500 text-center py-4">No recent transactions</p>
                </template>
            </div>
        </div>

    </div>

    <div x-show="showGoalConfirmModal" class="fixed inset-0 bg-black/80 backdrop-blur-md z-50 flex items-center justify-center p-4" x-cloak>
        <div @click.away="showGoalConfirmModal = false" 
             class="bg-stone-900 border border-stone-800 w-full max-w-sm rounded-3xl p-6 text-center shadow-2xl transform transition-all" 
             x-show="showGoalConfirmModal" 
             x-transition:enter="transition ease-out duration-300" 
             x-transition:enter-start="opacity-0 scale-90 translate-y-4" 
             x-transition:enter-end="opacity-100 scale-100 translate-y-0">
            
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-green-500/10 mb-4">
                <span class="material-symbols-outlined text-3xl text-green-500">task_alt</span>
            </div>
            
            <h3 class="text-xl font-bold text-white mb-2">Finish Workout?</h3>
            <p class="text-sm text-stone-400 mb-6 px-2" x-text="`Marking '${workoutToComplete.title}' as complete will update your stats.`"></p>
            
            <div class="grid grid-cols-2 gap-3">
                <button @click="showGoalConfirmModal = false" class="py-3 rounded-xl text-xs font-bold text-stone-400 bg-stone-800 hover:bg-stone-700 transition-colors">
                    Cancel
                </button>
                <button @click="confirmGoalAchieved()" class="py-3 rounded-xl text-xs font-bold text-white bg-green-600 hover:bg-green-500 shadow-lg shadow-green-900/20 transition-all active:scale-95">
                    Confirm
                </button>
            </div>
        </div>
    </div>

</section>