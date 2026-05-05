<!-- My Schedule Section -->
<section x-show="currentView==='schedule'" 
         x-transition:enter="transition ease-out duration-700"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="relative flex-1 flex flex-col h-full overflow-hidden bg-stone-950 font-sans" x-cloak>
    
    <div class="relative flex-1 overflow-y-auto scrollbar-hide p-6 md:p-10 pb-20">
        <!-- Show schedule if member is active -->
        <template x-if="profile.membershipStatus === 'active'" x-cloak>
        <div class="flex flex-col h-full">
            
            <!-- Header & Toolbar -->
            <div class="flex flex-col xl:flex-row justify-between items-start xl:items-end mb-8 gap-6">
                <div>
                     <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-orange-500/10 border border-orange-500/20 mb-4">
                        <span class="material-symbols-outlined text-xs text-orange-400">calendar_month</span>
                        <span class="text-xs font-bold text-orange-400 uppercase tracking-widest">My Schedule</span>
                    </div>
                    <h2 class="text-4xl font-bold text-white tracking-tight">Workout Plan</h2>
                    <p class="text-stone-400 mt-2">Manage your sessions and stay consistent.</p>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-4 w-full xl:w-auto bg-[#0c0a09] border border-white/10 p-2 rounded-2xl shadow-xl">
                    <!-- Date Nav -->
                    <div class="flex items-center gap-2 bg-stone-900/50 rounded-xl p-1 border border-white/5">
                        <button @click="navigateSchedulePrev()" class="p-2 rounded-lg text-stone-400 hover:text-white hover:bg-white/10 transition-colors">
                            <span class="material-symbols-outlined text-lg">chevron_left</span>
                        </button>
                        <h3 class="text-sm font-bold text-white w-32 text-center" x-text="scheduleHeader"></h3>
                        <button @click="navigateScheduleNext()" class="p-2 rounded-lg text-stone-400 hover:text-white hover:bg-white/10 transition-colors">
                            <span class="material-symbols-outlined text-lg">chevron_right</span>
                        </button>
                    </div>

                    <!-- View Switcher -->
                    <div class="flex items-center bg-stone-900/50 rounded-xl p-1 border border-white/5">
                        <template x-for="view in ['schedule', 'monthly', 'weekly', 'daily', 'list']">
                            <button @click="scheduleView = view" 
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider transition-all duration-300"
                                    :class="scheduleView === view ? 'bg-stone-700 text-white shadow-lg' : 'text-stone-500 hover:text-stone-300'"
                                    x-text="view === 'schedule' ? 'Calendar' : view">
                            </button>
                        </template>
                    </div>

                    <!-- Add Button -->
                    <button @click="openAddWorkoutModal()" class="w-full sm:w-auto px-6 py-2.5 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 transition-all flex items-center justify-center gap-2 whitespace-nowrap">
                        <span class="material-symbols-outlined text-sm">add</span>
                        <span class="text-sm">New Workout</span>
                    </button>

                    <!-- Clear Progress -->
                    <button @click="clearWorkoutProgress()" class="w-full sm:w-auto px-5 py-2.5 rounded-xl font-bold text-stone-300 border border-white/10 bg-stone-900/50 hover:bg-stone-800 hover:text-white transition-all flex items-center justify-center gap-2 whitespace-nowrap">
                        <span class="material-symbols-outlined text-sm">restart_alt</span>
                        <span class="text-sm">Clear Progress</span>
                    </button>

                    <!-- Clear Calendar Scopes -->
                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button @click="clearWorkoutsByScope('day')" class="px-3 py-2 rounded-lg text-[11px] font-bold text-stone-300 border border-white/10 bg-stone-900/50 hover:bg-stone-800 hover:text-white transition-all">Clear Day</button>
                        <button @click="clearWorkoutsByScope('week')" class="px-3 py-2 rounded-lg text-[11px] font-bold text-stone-300 border border-white/10 bg-stone-900/50 hover:bg-stone-800 hover:text-white transition-all">Clear Week</button>
                        <button @click="clearWorkoutsByScope('month')" class="px-3 py-2 rounded-lg text-[11px] font-bold text-stone-300 border border-white/10 bg-stone-900/50 hover:bg-stone-800 hover:text-white transition-all">Clear Month</button>
                        <button @click="clearWorkoutsByScope('all')" class="px-3 py-2 rounded-lg text-[11px] font-bold text-red-300 border border-red-500/30 bg-red-500/10 hover:bg-red-500/20 transition-all">Clear All</button>
                    </div>
                </div>
            </div>

            <div x-show="lastProgressClear" class="mb-4 inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-stone-900/50 border border-white/10 text-[11px] text-stone-400" x-cloak>
                <span class="material-symbols-outlined text-sm text-orange-400">history</span>
                <span x-text="`Last reset: ${lastProgressClear.completed_count} completed cleared (streak was ${lastProgressClear.streak_before})`"></span>
            </div>

            <div class="mb-6 rounded-2xl border border-white/10 bg-[#0c0a09] p-4">
                <div class="flex items-center justify-between gap-3">
                    <h4 class="text-sm font-bold text-white flex items-center gap-2">
                        <span class="material-symbols-outlined text-base text-orange-400">history</span>
                        Reset History
                    </h4>
                    <button @click="showResetHistoryPanel = !showResetHistoryPanel" class="text-xs font-bold text-stone-400 hover:text-white transition-colors" x-text="showResetHistoryPanel ? 'Hide' : 'Show'"></button>
                </div>

                <div x-show="showResetHistoryPanel" class="mt-4" x-cloak>
                    <template x-if="isLoadingProgressHistory">
                        <p class="text-xs text-stone-500">Loading reset history...</p>
                    </template>

                    <div class="space-y-2 max-h-48 overflow-y-auto" x-show="!isLoadingProgressHistory && progressClearHistory.length > 0" x-cloak>
                        <template x-for="entry in progressClearHistory" :key="entry.id">
                            <div class="flex items-center justify-between rounded-lg border border-white/5 bg-stone-900/50 p-3">
                                <div>
                                    <p class="text-xs font-semibold text-stone-200" x-text="`${entry.completed_count} completed cleared`"></p>
                                    <p class="text-[11px] text-stone-500" x-text="`Previous streak: ${entry.streak_before}`"></p>
                                </div>
                                <p class="text-[11px] text-stone-500" x-text="new Date(entry.cleared_at).toLocaleString()"></p>
                            </div>
                        </template>
                    </div>

                    <template x-if="!isLoadingProgressHistory && progressClearHistory.length === 0">
                        <p class="text-xs text-stone-500">No reset history yet.</p>
                    </template>
                </div>
            </div>

            <!-- Calendar View -->
            <div class="flex flex-col flex-1 relative group" x-show="scheduleView === 'schedule'" x-transition:enter="transition ease-out duration-300">
                <div class="absolute -inset-0.5 bg-gradient-to-br from-stone-800 to-stone-900 rounded-[2rem] opacity-50 blur"></div>
                
                <div class="relative bg-[#0c0a09] border border-white/10 rounded-[1.8rem] p-6 shadow-2xl overflow-hidden flex flex-col flex-1 min-h-[600px]">
                    <!-- Grid Header -->
                    <div class="grid grid-cols-7 gap-px mb-4">
                        <template x-for="dayName in ['SUN','MON','TUE','WED','THU','FRI','SAT']" :key="dayName">
                            <div class="text-center font-bold text-stone-600 text-[10px] uppercase tracking-widest py-2" x-text="dayName"></div>
                        </template>
                    </div>
                    
                    <!-- Days Grid -->
                    <div class="grid grid-cols-7 grid-rows-6 gap-2 flex-1">
                        <template x-for="day in calendarDays" :key="day.date ? day.date : 'empty-'+Math.random()">
                            <div x-data="{
                                    isToday() {
                                        if (!day.isCurrentMonth) return false;
                                        const today = new Date();
                                        const dayDate = new Date(day.dateISO + 'T00:00:00');
                                        return today.getFullYear() === dayDate.getFullYear() && today.getMonth() === dayDate.getMonth() && today.getDate() === dayDate.getDate();
                                    }
                                 }" 
                                 :class="{'opacity-30 bg-stone-900/20': !day.isCurrentMonth, 'bg-stone-900/40 hover:bg-stone-800/60 border border-white/5 hover:border-white/10': day.isCurrentMonth, 'ring-1 ring-orange-500/50 bg-orange-500/5': isToday()}" 
                                 class="rounded-xl p-2 flex flex-col transition-all cursor-pointer relative group/day min-h-[80px]" 
                                 @click="day.isCurrentMonth ? openDayWorkoutsModal(day.dateISO) : null">
                                
                                <div class="flex justify-between items-start mb-1">
                                    <span :class="isToday() ? 'text-orange-500' : (day.isCurrentMonth ? 'text-stone-300' : 'text-stone-600')" class="text-sm font-bold" x-text="day.date"></span>
                                    <div class="flex items-center gap-1 opacity-0 group-hover/day:opacity-100 transition-opacity">
                                        <button x-show="day.isCurrentMonth" @click.stop="clearWorkoutsByScope('day', day.dateISO)" class="text-stone-500 hover:text-red-400" title="Clear this day">
                                            <span class="material-symbols-outlined text-sm">delete</span>
                                        </button>
                                        <button x-show="day.isCurrentMonth" @click.stop="openAddWorkoutModal(day.dateISO)" class="text-stone-500 hover:text-white" title="Add workout">
                                            <span class="material-symbols-outlined text-sm">add</span>
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="space-y-1 overflow-hidden">
                                    <template x-for="workout in getWorkoutsForDay(day.dateISO).slice(0, 3)" :key="workout.id">
                                        <div class="text-[10px] px-2 py-0.5 rounded-md truncate font-medium flex items-center gap-1"
                                             :class="(workout.status || '').toLowerCase() === 'completed' ? 'bg-green-500/20 text-green-300' : (workout.type === 'Cardio' ? 'bg-blue-500/20 text-blue-300' : (workout.type === 'Strength Training' ? 'bg-orange-500/20 text-orange-300' : 'bg-purple-500/20 text-purple-300'))">
                                            <div class="w-1 h-1 rounded-full" :class="(workout.status || '').toLowerCase() === 'completed' ? 'bg-green-400' : (workout.type === 'Cardio' ? 'bg-blue-400' : 'bg-orange-400')"></div>
                                            <span x-text="workout.title"></span>
                                        </div>
                                    </template>
                                    <template x-if="getWorkoutsForDay(day.dateISO).length > 3">
                                        <div class="text-[9px] text-stone-500 font-bold px-1">+<span x-text="getWorkoutsForDay(day.dateISO).length - 3"></span> more</div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            

            <!-- List/Weekly Views Container -->
            <div class="flex-1 overflow-y-auto scrollbar-hide relative group" x-show="['monthly', 'weekly', 'daily', 'list'].includes(scheduleView)" x-transition>
                 
                <!-- Weekly View -->
                <div x-show="scheduleView === 'weekly'" class="grid grid-cols-1 md:grid-cols-7 gap-4 min-h-full">
                    <template x-for="day in weeklySchedule" :key="day.date.toISOString()">
                        <div class="bg-[#0c0a09] border border-white/10 rounded-2xl p-4 flex flex-col min-h-[200px] hover:border-white/20 transition-colors">
                            <div class="flex justify-between items-center mb-4 pb-2 border-b border-white/5">
                                <span class="font-bold text-stone-400 text-xs uppercase tracking-widest" x-text="day.dayName"></span>
                                <span class="font-bold text-white text-lg" :class="{'text-orange-500': new Date().toDateString() === day.date.toDateString()}" x-text="day.dayNum"></span>
                            </div>
                            <div class="space-y-2 flex-1">
                                <template x-if="day.workouts.length > 0">
                                    <template x-for="workout in day.workouts" :key="workout.id">
                                        <div class="bg-stone-900/50 p-3 rounded-xl border border-white/5 hover:bg-stone-800 transition-colors group/card relative">
                                            <div class="flex justify-between items-start mb-1">
                                                <span class="text-xs font-bold text-white truncate" x-text="workout.title"></span>
                                            </div>
                                            <div class="text-[10px] text-stone-500 mb-2" x-text="workout.time"></div>
                                            
                                            <div class="flex justify-end gap-1 opacity-0 group-hover/card:opacity-100 transition-opacity">
                                                 <button @click.prevent="markWorkoutAsCompleted(workout.id)" class="text-stone-500 hover:text-green-400" title="Complete"><span class="material-symbols-outlined text-sm">check_circle</span></button>
                                                 <button @click.prevent="cancelWorkout(workout.id)" class="text-stone-500 hover:text-red-400" title="Delete"><span class="material-symbols-outlined text-sm">delete</span></button>
                                            </div>
                                            
                                            <!-- Status Indicator -->
                                            <div class="absolute left-0 top-3 bottom-3 w-0.5 rounded-r-full" :class="getWorkoutColor(workout.type).replace('text-', 'bg-').replace('bg-', 'bg-opacity-100 bg-')"></div>
                                        </div>
                                    </template>
                                </template>
                                <template x-if="day.workouts.length === 0">
                                    <div class="flex-1 flex flex-col items-center justify-center text-stone-700">
                                        <span class="material-symbols-outlined text-xl mb-1">block</span>
                                        <span class="text-[10px]">Rest Day</span>
                                    </div>
                                </template>
                            </div>
                            <button @click="openAddWorkoutModal(day.date.toISOString().slice(0,10))" class="mt-4 w-full py-2 rounded-lg border border-dashed border-stone-800 text-stone-600 hover:text-white hover:border-stone-600 text-xs font-bold transition-all">
                                + Add
                            </button>
                        </div>
                    </template>
                </div>

                <!-- List/Daily/Monthly Items -->
                <div x-show="['list', 'daily', 'monthly'].includes(scheduleView)" class="space-y-4">
                    <div x-show="scheduleView === 'list'" class="flex justify-end" x-cloak>
                        <button @click="clearWorkoutProgress()" class="px-4 py-2 rounded-lg text-xs font-bold text-stone-300 border border-white/10 bg-stone-900/50 hover:bg-stone-800 hover:text-white transition-all">
                            Clear Progress in List
                        </button>
                    </div>

                    <template x-for="workout in (
                        scheduleView === 'daily' ? dailySchedule.workouts : 
                        (scheduleView === 'monthly' ? getMonthlyWorkouts() : scheduledWorkouts)
                    )" :key="workout.id">
                        <div class="group bg-[#0c0a09] border border-white/10 rounded-2xl p-5 hover:border-white/20 transition-all flex items-center gap-6 relative overflow-hidden">
                            <!-- Left Accent -->
                            <div class="absolute left-0 top-0 bottom-0 w-1" :class="getWorkoutColor(workout.type).replace('text-', 'bg-').replace('bg-', 'bg-opacity-100 bg-')"></div>
                            
                            <!-- Date Box -->
                            <div class="flex flex-col items-center justify-center w-16 h-16 rounded-xl bg-stone-900/50 border border-white/5 flex-shrink-0">
                                <span class="text-[10px] font-bold text-stone-500 uppercase" x-text="new Date(workout.date + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'short' })"></span>
                                <span class="text-xl font-bold text-white" x-text="new Date(workout.date + 'T00:00:00').getDate()"></span>
                            </div>

                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-3 mb-1">
                                    <h4 class="text-lg font-bold text-white truncate" x-text="workout.title"></h4>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border border-white/10 text-stone-400 uppercase tracking-wider" x-text="workout.type"></span>
                                </div>
                                <div class="flex items-center gap-4 text-sm text-stone-500">
                                    <span class="flex items-center gap-1"><span class="material-symbols-outlined text-sm">schedule</span> <span x-text="workout.time"></span></span>
                                    <span class="flex items-center gap-1" x-show="(workout.recurrence || workout.recurring || 'none') !== 'none'"><span class="material-symbols-outlined text-sm">repeat</span> <span x-text="(workout.recurrence || workout.recurring)"></span></span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="flex items-center gap-2">
                                <template x-if="!workout.status || ['scheduled', 'confirmed', 'pending'].includes(workout.status.toLowerCase())">
                                    <div class="flex items-center gap-2">
                                        <button @click.prevent="markWorkoutAsCompleted(workout.id)" class="p-2 rounded-full bg-stone-900 text-stone-400 hover:text-green-400 hover:bg-green-500/10 transition-colors border border-white/5" title="Complete">
                                            <span class="material-symbols-outlined text-xl">check</span>
                                        </button>
                                        <button @click.prevent="cancelWorkout(workout.id)" class="p-2 rounded-full bg-stone-900 text-stone-400 hover:text-red-400 hover:bg-red-500/10 transition-colors border border-white/5" title="Cancel">
                                            <span class="material-symbols-outlined text-xl">close</span>
                                        </button>
                                    </div>
                                </template>
                                <div x-show="workout.status === 'completed'" class="flex items-center gap-2 px-4 py-2 rounded-full bg-green-500/10 text-green-400 border border-green-500/20">
                                    <span class="material-symbols-outlined text-lg">verified</span>
                                    <span class="text-xs font-bold uppercase">Done</span>
                                </div>
                            </div>
                        </div>
                    </template>
                    
                    <!-- Empty State -->
                    <template x-if="(scheduleView === 'daily' ? dailySchedule.workouts : (scheduleView === 'monthly' ? getMonthlyWorkouts() : scheduledWorkouts)).length === 0">
                        <div class="flex flex-col items-center justify-center py-24 text-stone-600">
                            <div class="w-20 h-20 rounded-full bg-stone-900/50 flex items-center justify-center mb-4 border border-stone-800">
                                <span class="material-symbols-outlined text-4xl opacity-50">event_busy</span>
                            </div>
                            <h3 class="text-lg font-bold text-stone-400">No workouts found</h3>
                            <p class="text-sm">Add a new workout to get started.</p>
                        </div>
                    </template>
                </div>
            </div>

        </div>
        </template>

        <!-- Locked State -->
        <template x-if="profile.membershipStatus !== 'active'">
            <div class="flex-1 flex items-center justify-center h-full">
                <div class="relative max-w-md w-full p-8 rounded-[2rem] bg-[#0c0a09] border border-white/10 text-center shadow-2xl overflow-hidden group">
                    <div class="absolute inset-0 bg-gradient-to-b from-orange-500/5 to-transparent pointer-events-none"></div>
                    <div class="relative z-10">
                        <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-stone-800 to-stone-900 border border-white/10 flex items-center justify-center mx-auto mb-6 shadow-lg group-hover:scale-110 transition-transform duration-500">
                            <span class="material-symbols-outlined text-4xl text-orange-500">lock</span>
                        </div>
                        <h3 class="text-2xl font-bold text-white mb-2">Member-Only Feature</h3>
                        <p class="text-stone-400 mb-8 leading-relaxed">Unlock the full schedule to plan your workouts, track progress, and build your routine.</p>
                        <button @click="setView('membership')" class="w-full py-4 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 hover:scale-[1.02] active:scale-[0.98] transition-all duration-300">
                            Upgrade Membership
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</section>

<!-- Add New Workout Modal -->
<div x-show="showAddWorkoutModal" 
     class="fixed inset-0 bg-stone-950/80 backdrop-blur-sm z-50 flex items-center justify-center p-4" 
     x-transition.opacity x-cloak>
    
    <div @click.away="showAddWorkoutModal = false" 
         class="relative w-full max-w-lg bg-[#0c0a09] border border-white/10 rounded-[2rem] p-8 shadow-2xl" 
         x-show="showAddWorkoutModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-95 translate-y-4"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0">
        
        <div class="flex justify-between items-center mb-8">
            <h3 class="text-2xl font-bold text-white flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-stone-800 flex items-center justify-center border border-white/10">
                    <span class="material-symbols-outlined text-orange-500 text-xl">add</span>
                </div>
                Add Workout
            </h3>
            <button @click="showAddWorkoutModal = false" class="text-stone-500 hover:text-white transition-colors">
                <span class="material-symbols-outlined text-2xl">close</span>
            </button>
        </div>

        <form @submit.prevent="addWorkout" class="space-y-6">
            <input type="hidden" name="timezone" x-model="newWorkout.timezone">
            
            <div class="group/input">
                <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Title</label>
                <input type="text" x-model="newWorkout.title" placeholder="e.g. Morning Cardio" 
                       class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl px-4 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold" required>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="group/input">
                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Date</label>
                    <input type="date" x-model="newWorkout.date" :min="minDate" 
                           class="w-full bg-stone-900/50 border border-white/10 text-white rounded-xl px-4 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all font-medium [color-scheme:dark]" required>
                </div>
                <div class="group/input">
                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Time</label>
                    <input type="time" x-model="newWorkout.time" 
                           class="w-full bg-stone-900/50 border border-white/10 text-white rounded-xl px-4 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all font-medium [color-scheme:dark]" required>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="group/input">
                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Type</label>
                    <select x-model="newWorkout.type" class="w-full bg-stone-900/50 border border-white/10 text-white rounded-xl px-4 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all font-medium appearance-none">
                        <option>Cardio</option>
                        <option>Strength Training</option>
                        <option>Flexibility</option>
                        <option>Sports</option>
                        <option>Other</option>
                    </select>
                </div>
                <div class="group/input">
                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Recurrence (repeats future dates)</label>
                    <select x-model="newWorkout.recurrence" class="w-full bg-stone-900/50 border border-white/10 text-white rounded-xl px-4 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all font-medium appearance-none">
                        <option value="none">Once</option>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>
            </div>

            <div class="flex gap-4 pt-4">
                <button type="button" @click="showAddWorkoutModal = false" class="flex-1 py-4 rounded-xl font-bold text-stone-400 bg-stone-900 border border-white/5 hover:bg-stone-800 hover:text-white transition-all">
                    Cancel
                </button>
                <button type="submit" class="flex-[2] py-4 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 hover:scale-[1.02] active:scale-[0.98] transition-all">
                    Save Workout
                </button>
            </div>
        </form>
    </div>
</div>