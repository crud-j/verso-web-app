<section x-show="currentView==='bmi_calculator'" 
         x-transition:enter="transition ease-out duration-700"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="relative flex-1 flex flex-col h-full overflow-hidden bg-stone-950 font-sans" x-cloak>

    <div class="relative flex-1 overflow-y-auto scrollbar-hide p-6 md:p-10 pb-20">
        
        <!-- Header -->
        <header class="flex flex-col md:flex-row justify-between items-start md:items-end mb-12">
            <div>
                 <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-500/10 border border-blue-500/20 mb-4">
                    <span class="material-symbols-outlined text-xs text-blue-400">monitor_heart</span>
                    <span class="text-xs font-bold text-blue-400 uppercase tracking-widest">Health Tracker</span>
                </div>
                <h2 class="text-4xl font-bold text-white tracking-tight">BMI Calculator</h2>
                <p class="text-stone-400 mt-2">Track your body mass index and stay healthy.</p>
            </div>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
            
            <!-- Main Calculator Card -->
            <div class="lg:col-span-2 relative group">
                <!-- Glow Effect -->
                 <div class="absolute -inset-0.5 bg-gradient-to-br from-stone-700 to-stone-800 rounded-[2rem] opacity-50 blur"></div>
                 
                 <div class="relative bg-[#0c0a09] border border-white/10 rounded-[1.8rem] p-8 shadow-2xl overflow-hidden">
                    
                    <!-- Background blobs for card -->
                    <div class="absolute top-0 right-0 w-64 h-64 bg-white/5 rounded-full blur-[80px] -mr-16 -mt-16 pointer-events-none"></div>

                    <!-- Toggle & Header -->
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between mb-8 gap-4 relative z-10">
                        <h3 class="text-xl font-bold text-white flex items-center gap-2">
                            <span class="material-symbols-outlined text-stone-500">tune</span>
                            Input Details
                        </h3>
                        
                        <!-- Modern Toggle -->
                        <div class="bg-stone-900 border border-white/5 p-1 rounded-xl flex items-center shadow-inner">
                            <button @click="bmiUnit = 'metric'" 
                                    class="px-5 py-2 rounded-lg text-sm font-semibold transition-all duration-300 relative"
                                    :class="bmiUnit === 'metric' ? 'text-white shadow-lg bg-stone-800 border border-white/10' : 'text-stone-500 hover:text-stone-300'">
                                Metric
                            </button>
                            <button @click="bmiUnit = 'imperial'" 
                                    class="px-5 py-2 rounded-lg text-sm font-semibold transition-all duration-300 relative"
                                    :class="bmiUnit === 'imperial' ? 'text-white shadow-lg bg-stone-800 border border-white/10' : 'text-stone-500 hover:text-stone-300'">
                                Imperial
                            </button>
                        </div>
                    </div>

                    <!-- Inputs -->
                    <div class="relative z-10">
                        <!-- Metric -->
                        <div x-show="bmiUnit === 'metric'" x-transition:enter="transition ease-out duration-300" class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                            <div class="group/input">
                                <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Height (cm)</label>
                                <div class="relative">
                                    <input type="number" x-model.number="bmiHeightCm" placeholder="175" 
                                           class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl pl-4 pr-12 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 font-medium">cm</span>
                                </div>
                            </div>
                            <div class="group/input">
                                <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Weight (kg)</label>
                                <div class="relative">
                                    <input type="number" x-model.number="bmiWeightKg" placeholder="70" 
                                           class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl pl-4 pr-12 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 font-medium">kg</span>
                                </div>
                            </div>
                        </div>

                        <!-- Imperial -->
                        <div x-show="bmiUnit === 'imperial'" x-transition:enter="transition ease-out duration-300" class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Feet</label>
                                    <div class="relative">
                                        <input type="number" x-model.number="bmiHeightFt" placeholder="5" 
                                            class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl pl-4 pr-10 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold">
                                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 font-medium">ft</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Inches</label>
                                    <div class="relative">
                                        <input type="number" x-model.number="bmiHeightIn" placeholder="9" 
                                            class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl pl-4 pr-10 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold">
                                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 font-medium">in</span>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">Weight (lbs)</label>
                                <div class="relative">
                                    <input type="number" x-model.number="bmiWeightLbs" placeholder="154" 
                                           class="w-full bg-stone-900/50 border border-white/10 text-white text-lg rounded-xl pl-4 pr-12 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-bold">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 font-medium">lbs</span>
                                </div>
                            </div>
                        </div>

                        <button @click="calculateBmi()" 
                                class="w-full py-4 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 transform hover:scale-[1.01] active:scale-[0.99] transition-all duration-300 flex items-center justify-center gap-2">
                            <span class="material-symbols-outlined">calculate</span>
                            Calculate Result
                        </button>
                    </div>

                    <!-- Result Section -->
                    <div x-show="bmiResult" 
                         x-transition:enter="transition ease-out duration-500"
                         x-transition:enter-start="opacity-0 translate-y-8"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         class="mt-10 border-t border-white/10 pt-8 relative z-10">
                        
                        <div class="bg-gradient-to-br from-stone-800/50 to-stone-900/50 rounded-2xl p-1 border border-white/5">
                            <div class="bg-stone-950/80 rounded-xl p-6 md:p-8 flex flex-col md:flex-row items-center gap-8 md:gap-12">
                                
                                <!-- Number Circle -->
                                <div class="relative">
                                    <div class="w-32 h-32 rounded-full border-4 flex flex-col items-center justify-center relative z-10"
                                         :class="bmiResult ? (bmiResult.color === 'text-green-500' ? 'border-green-500/30 bg-green-500/5' : (bmiResult.color === 'text-yellow-500' ? 'border-yellow-500/30 bg-yellow-500/5' : 'border-red-500/30 bg-red-500/5')) : 'border-stone-700'">
                                        <span class="text-xs font-bold text-stone-500 uppercase tracking-widest mb-1">BMI</span>
                                        <span class="text-4xl font-bold text-white tracking-tighter" x-text="bmiResult.value"></span>
                                    </div>
                                    <!-- Glow behind circle -->
                                    <div class="absolute inset-0 rounded-full blur-xl opacity-20"
                                         :class="bmiResult ? (bmiResult.color === 'text-green-500' ? 'bg-green-500' : (bmiResult.color === 'text-yellow-500' ? 'bg-yellow-500' : 'bg-red-500')) : ''"></div>
                                </div>

                                <div class="flex-1 text-center md:text-left">
                                    <p class="text-stone-400 text-sm font-medium uppercase tracking-wider mb-2">Health Category</p>
                                    <h4 class="text-3xl font-bold mb-4" :class="bmiResult.color" x-text="bmiResult.category"></h4>
                                    
                                    <div class="bg-white/5 rounded-xl p-4 border border-white/5">
                                        <h5 class="text-white font-bold text-sm mb-3 flex items-center gap-2">
                                            <span class="material-symbols-outlined text-orange-400 text-sm">fitness_center</span>
                                            Recommended Plan
                                        </h5>
                                        <ul class="space-y-2">
                                            <template x-for="suggestion in bmiResult.suggestions">
                                                <li class="flex items-start gap-2 text-stone-300 text-sm text-left">
                                                    <span class="material-symbols-outlined text-[14px] mt-0.5 text-stone-500">arrow_right</span>
                                                    <span x-text="suggestion"></span>
                                                </li>
                                            </template>
                                        </ul>
                                    </div>
                                    
                                    <button @click="saveBmiResult()" class="mt-6 text-sm font-semibold text-stone-400 hover:text-white flex items-center gap-2 transition-colors mx-auto md:mx-0">
                                        <span class="material-symbols-outlined">save_alt</span>
                                        Save to History
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- History Card -->
            <div class="lg:col-span-1 h-full max-h-[600px] flex flex-col">
                <div class="bg-[#0c0a09] border border-white/10 rounded-[1.8rem] p-6 shadow-2xl flex flex-col h-full overflow-hidden relative">
                     <!-- Inner sheen -->
                     <div class="absolute inset-0 bg-gradient-to-b from-white/5 to-transparent pointer-events-none"></div>

                    <div class="flex items-center justify-between mb-6 relative z-10">
                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                            <span class="material-symbols-outlined text-stone-400">history</span>
                            Recent Logs
                        </h3>
                         <span class="text-xs font-bold bg-stone-800 text-stone-400 px-2 py-1 rounded-md border border-white/5" x-text="bmiHistory.length"></span>
                    </div>

                    <div class="flex-1 overflow-y-auto scrollbar-hide space-y-3 relative z-10 pr-2">
                        <template x-for="entry in bmiHistory" :key="entry.id">
                            <div class="group bg-stone-900/40 hover:bg-stone-800/60 border border-white/5 hover:border-white/10 p-4 rounded-xl transition-all duration-300 relative overflow-hidden">
                                <div class="absolute left-0 top-0 bottom-0 w-1" :class="getBmiCategoryColor(entry.category).replace('text-', 'bg-')"></div>
                                <div class="flex justify-between items-start pl-2">
                                    <div>
                                        <div class="flex items-baseline gap-2">
                                            <span class="text-2xl font-bold text-white tracking-tight" x-text="entry.bmi_value"></span>
                                            <span class="text-xs text-stone-500 font-medium">BMI</span>
                                        </div>
                                        <p class="text-xs font-bold mt-1" :class="getBmiCategoryColor(entry.category)" x-text="entry.category"></p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-[10px] text-stone-500 font-medium uppercase tracking-wider" x-text="new Date(entry.created_at).toLocaleDateString(undefined, {month:'short', day:'numeric'})"></p>
                                        <p class="text-[10px] text-stone-600 mt-0.5" x-text="new Date(entry.created_at).toLocaleTimeString(undefined, {hour: '2-digit', minute:'2-digit'})"></p>
                                    </div>
                                </div>
                            </div>
                        </template>
                        
                        <template x-if="bmiHistory.length === 0">
                            <div class="flex flex-col items-center justify-center h-48 text-stone-600">
                                <span class="material-symbols-outlined text-4xl mb-2 opacity-50">format_list_bulleted</span>
                                <p class="text-sm">No saved history yet</p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

        </div>
    </div>
</section>