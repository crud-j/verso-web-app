<section x-show="currentView==='membership'" 
         x-transition:enter="transition ease-out duration-700"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="relative flex-1 flex flex-col h-full overflow-hidden bg-stone-950 font-sans" x-cloak>

    <!-- Ambient Background Effects -->
    <div class="absolute inset-0 w-full h-full overflow-hidden pointer-events-none z-0">
        <div class="absolute top-[-20%] left-[-10%] w-[800px] h-[800px] bg-orange-600/10 rounded-full blur-[140px] mix-blend-screen animate-pulse"></div>
        <div class="absolute bottom-[-10%] right-[-10%] w-[600px] h-[600px] bg-blue-600/5 rounded-full blur-[140px] mix-blend-screen"></div>
        <div class="absolute top-[20%] left-[50%] -translate-x-1/2 w-[400px] h-[400px] bg-purple-500/5 rounded-full blur-[100px]"></div>
    </div>

    <!-- Main Content Container -->
    <div class="relative z-10 flex-1 overflow-y-auto scrollbar-hide">
        <div class="max-w-7xl mx-auto p-6 md:p-10 pb-20">
        
            <!-- Header Section -->
            <header class="flex flex-col md:flex-row justify-between items-start md:items-end mb-16 gap-6">
                <div class="max-w-xl">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-orange-500/10 border border-orange-500/20 mb-4">
                        <span class="relative flex h-2 w-2">
                          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-orange-400 opacity-75"></span>
                          <span class="relative inline-flex rounded-full h-2 w-2 bg-orange-500"></span>
                        </span>
                        <span class="text-xs font-bold text-orange-400 uppercase tracking-widest">Pricing Plans</span>
                    </div>
                    <h2 class="text-4xl md:text-5xl font-bold text-white tracking-tight leading-tight">Choose your path <br class="hidden md:block" />to <span class="text-transparent bg-clip-text bg-gradient-to-r from-orange-400 to-amber-200">greatness.</span></h2>
                    <p class="text-stone-400 mt-4 text-lg leading-relaxed">Unlock your potential with plans designed for flexibility and performance.</p>
                </div>

                <!-- User Profile Pill -->
                <div class="flex items-center gap-3 bg-stone-900/60 backdrop-blur-md border border-white/10 pr-6 pl-2 py-2 rounded-full shadow-2xl hover:border-white/20 transition-colors duration-300">
                    <img :src="profile.avatar" class="w-10 h-10 rounded-full object-cover ring-2 ring-stone-800" alt="User Avatar" />
                    <div class="flex flex-col">
                        <span class="text-xs text-stone-400 uppercase tracking-wider font-semibold">Logged in as</span>
                        <span class="text-sm font-bold text-white leading-none" x-text="profile.fullName"></span>
                    </div>
                </div>
            </header>

            <!-- Pricing Grid -->
            <div id="membership-plans" class="space-y-20">
                
                <!-- Main Cards -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start relative">
                    
                    <!-- Card 1: Coaching -->
                    <div class="group relative flex flex-col h-full pt-6">
                        <div class="absolute inset-0 bg-gradient-to-b from-stone-800/40 to-stone-900/40 backdrop-blur-xl rounded-[2rem] border border-white/5 shadow-lg transition-all duration-500 group-hover:border-white/10 group-hover:shadow-xl group-hover:-translate-y-1"></div>
                        <div class="relative p-8 flex flex-col h-full z-10">
                            <!-- Icon -->
                            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-blue-500/10 to-purple-500/10 flex items-center justify-center mb-6 border border-blue-500/20 shadow-[0_0_20px_rgba(59,130,246,0.1)] group-hover:scale-110 transition-transform duration-500">
                                <span class="material-symbols-outlined text-blue-400 text-2xl">fitness_center</span>
                            </div>
                            
                            <h3 class="text-2xl font-bold text-white tracking-tight">Coaching</h3>
                            <p class="text-stone-400 text-sm mt-2 leading-relaxed">Personalized guidance to perfect every rep.</p>
                            
                            <!-- Price Block -->
                            <div class="my-8">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-sm font-medium text-stone-500 self-start mt-2">₱</span>
                                    <span class="text-5xl font-bold text-white tracking-tighter" :class="{'line-through text-stone-600 !text-3xl': isStudentDiscountActive}">150</span>
                                    <span x-show="isStudentDiscountActive" class="text-5xl font-bold text-green-400 tracking-tighter" x-text="getDiscountedPrice(150).toFixed(0)"></span>
                                </div>
                                <div class="text-stone-500 text-sm font-medium mt-1">per session</div>
                            </div>

                            <!-- Features List -->
                            <div class="space-y-4 mb-8 flex-grow">
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">1 Week</span>
                                    <span class="font-bold text-white">₱600</span>
                                </div>
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">2 Weeks</span>
                                    <span class="font-bold text-white">₱1,200</span>
                                </div>
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">1 Month</span>
                                    <span class="font-bold text-white">₱2,500</span>
                                </div>
                            </div>

                            <button @click="setView('booking')" class="w-full py-4 rounded-xl text-white font-semibold bg-white/5 hover:bg-white/10 border border-white/10 hover:border-white/20 transition-all duration-300 flex items-center justify-center gap-2 group-hover:text-blue-200">
                                Book Session
                                <span class="material-symbols-outlined text-sm transition-transform group-hover:translate-x-1">arrow_forward</span>
                            </button>
                        </div>
                    </div>

                    <!-- Card 2: Full Access (Hero) -->
                    <div class="relative flex flex-col h-full transform lg:-translate-y-6 lg:scale-105 z-20">
                        <!-- Glow Effect -->
                        <div class="absolute -inset-1 bg-gradient-to-b from-orange-500 to-amber-600 rounded-[2.2rem] blur opacity-30 transition duration-1000 group-hover:opacity-50"></div>
                        
                        <div class="absolute inset-0 bg-[#0c0a09] backdrop-blur-3xl rounded-[2rem] border border-orange-500/30 shadow-2xl"></div>
                        
                        <!-- Most Popular Badge -->
                        <div class="absolute -top-4 inset-x-0 flex justify-center z-30">
                            <span class="bg-gradient-to-r from-orange-600 to-amber-500 text-white text-[10px] font-bold px-4 py-1.5 rounded-full shadow-lg shadow-orange-900/50 uppercase tracking-widest border border-orange-400/50 flex items-center gap-2">
                                <span class="material-symbols-outlined text-xs">star</span> Most Popular
                            </span>
                        </div>

                        <div class="relative p-8 lg:p-10 flex flex-col h-full z-20">
                            <div class="text-center mb-8">
                                <h3 class="text-3xl font-bold text-white tracking-tight">Full Access</h3>
                                <p class="text-orange-200/60 text-sm mt-2">The complete Verso experience.</p>
                            </div>

                            <div class="text-center mb-8 relative">
                                <div class="inline-flex items-baseline justify-center gap-1 relative">
                                    <span class="text-2xl font-bold text-stone-500 self-start mt-2">₱</span>
                                    <span class="text-7xl font-bold text-transparent bg-clip-text bg-gradient-to-b from-white to-stone-400 tracking-tighter" 
                                          :class="{'line-through !text-stone-600 !text-5xl !bg-none': isStudentDiscountActive}">850</span>
                                    <span x-show="isStudentDiscountActive" class="text-7xl font-bold text-green-400 tracking-tighter" x-text="getDiscountedPrice(850).toFixed(0)"></span>
                                </div>
                                <div class="text-stone-500 font-medium uppercase tracking-widest text-xs mt-2">Per Year</div>
                                
                                <template x-if="isStudentDiscountActive">
                                    <div class="absolute top-0 right-0 -mr-4 -mt-2 rotate-12 bg-green-500/20 text-green-400 text-[10px] font-bold px-2 py-1 rounded border border-green-500/30">
                                        -20% OFF
                                    </div>
                                </template>
                            </div>

                            <div class="bg-white/5 rounded-2xl p-6 mb-8 border border-white/5">
                                <ul class="space-y-4 text-stone-200 text-sm">
                                    <li class="flex items-start gap-3">
                                        <div class="mt-0.5 min-w-[20px] h-5 rounded-full bg-orange-500 flex items-center justify-center text-white shadow-lg shadow-orange-500/30"><span class="material-symbols-outlined text-[12px] font-bold">check</span></div>
                                        <span class="leading-tight">Unlimited 24/7 Gym Access</span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <div class="mt-0.5 min-w-[20px] h-5 rounded-full bg-orange-500 flex items-center justify-center text-white shadow-lg shadow-orange-500/30"><span class="material-symbols-outlined text-[12px] font-bold">check</span></div>
                                        <span class="leading-tight">Free Premium Treadmill Use</span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <div class="mt-0.5 min-w-[20px] h-5 rounded-full bg-orange-500 flex items-center justify-center text-white shadow-lg shadow-orange-500/30"><span class="material-symbols-outlined text-[12px] font-bold">check</span></div>
                                        <span class="leading-tight">Community & Buddy Features</span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <div class="mt-0.5 min-w-[20px] h-5 rounded-full bg-orange-500 flex items-center justify-center text-white shadow-lg shadow-orange-500/30"><span class="material-symbols-outlined text-[12px] font-bold">check</span></div>
                                        <span class="leading-tight">Exclusive Member Merchandise</span>
                                    </li>
                                </ul>
                            </div>

                            <div class="mt-auto">
                                <template x-if="profile.membershipStatus === 'active'">
                                    <button disabled class="w-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 font-bold py-4 rounded-xl cursor-not-allowed flex items-center justify-center gap-2">
                                        <span class="material-symbols-outlined text-xl">verified</span>
                                        <span>Already Active</span>
                                    </button>
                                </template>
                                <template x-if="hasPendingPaymentForPlan('yearly_membership')">
                                    <button disabled class="w-full bg-yellow-500/10 text-yellow-400 border border-yellow-500/30 font-bold py-4 rounded-xl cursor-not-allowed flex items-center justify-center gap-2 animate-pulse">
                                        <span class="material-symbols-outlined animate-spin text-xl">sync</span>
                                        <span>Processing Payment...</span>
                                    </button>
                                </template>
                                <template x-if="!hasPendingPaymentForPlan('yearly_membership') && profile.membershipStatus !== 'active'">
                                    <button @click="openPaymentModal('yearly_membership', 'Yearly Membership', isStudentDiscountActive ? getDiscountedPrice(850) : 850)" 
                                        :disabled="isSubmittingPayment"
                                        class="w-full bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 text-white font-bold py-4 rounded-xl shadow-lg shadow-orange-900/40 hover:shadow-orange-600/40 hover:scale-[1.02] active:scale-[0.98] transition-all duration-300 relative overflow-hidden group disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100">
                                        <div class="absolute inset-0 bg-white/20 translate-y-full group-hover:translate-y-0 transition-transform duration-500 blur-md"></div>
                                        <span class="relative">Get Started Now</span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Card 3: Flex Access -->
                    <div class="group relative flex flex-col h-full pt-6">
                        <div class="absolute inset-0 bg-gradient-to-b from-stone-800/40 to-stone-900/40 backdrop-blur-xl rounded-[2rem] border border-white/5 shadow-lg transition-all duration-500 group-hover:border-white/10 group-hover:shadow-xl group-hover:-translate-y-1"></div>
                        <div class="relative p-8 flex flex-col h-full z-10">
                            <!-- Icon -->
                            <div class="w-14 h-14 rounded-2xl bg-gradient-to-br from-stone-700 to-stone-600 flex items-center justify-center mb-6 border border-white/10 shadow-[0_0_20px_rgba(255,255,255,0.05)] group-hover:scale-110 transition-transform duration-500">
                                <span class="material-symbols-outlined text-white text-2xl">timer</span>
                            </div>
                            
                            <h3 class="text-2xl font-bold text-white tracking-tight">Flex Access</h3>
                            <p class="text-stone-400 text-sm mt-2 leading-relaxed">Short-term passes for visitors & travelers.</p>
                            
                            <!-- Price Block -->
                            <div class="my-8">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-sm font-medium text-stone-500 self-start mt-2">₱</span>
                                    <span class="text-5xl font-bold text-white tracking-tighter" :class="{'line-through text-stone-600 !text-3xl': isStudentDiscountActive}">60</span>
                                    <span x-show="isStudentDiscountActive" class="text-5xl font-bold text-green-400 tracking-tighter" x-text="getDiscountedPrice(60).toFixed(0)"></span>
                                </div>
                                <div class="text-stone-500 text-sm font-medium mt-1">per walk-in</div>
                            </div>

                            <!-- Features List -->
                            <div class="space-y-4 mb-8 flex-grow">
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">1 Week</span>
                                    <span class="font-bold text-white">₱250</span>
                                </div>
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">2 Weeks</span>
                                    <span class="font-bold text-white">₱500</span>
                                </div>
                                <div class="flex justify-between items-center py-3 border-b border-white/5 group-hover:border-white/10 transition-colors">
                                    <span class="text-stone-300 text-sm">1 Month</span>
                                    <span class="font-bold text-white">₱1,000</span>
                                </div>
                            </div>

                            <button @click="openGymFeesModal()" class="w-full py-4 rounded-xl text-white font-semibold bg-white/5 hover:bg-white/10 border border-white/10 hover:border-white/20 transition-all duration-300 flex items-center justify-center gap-2 group-hover:text-stone-200">
                                View Details
                                <span class="material-symbols-outlined text-sm transition-transform group-hover:translate-x-1">arrow_forward</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Bundles Section -->
                <div class="relative">
                    <div class="flex flex-col md:flex-row md:items-center gap-4 mb-8">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-orange-500 to-red-500 flex items-center justify-center shadow-lg shadow-orange-900/20">
                                <span class="material-symbols-outlined text-white text-xl">layers</span>
                            </div>
                            <h3 class="text-2xl font-bold text-white tracking-tight">Transformation Bundles</h3>
                        </div>
                        <div class="h-px bg-gradient-to-r from-white/10 to-transparent flex-grow hidden md:block"></div>
                        <span class="text-stone-500 text-xs font-bold uppercase tracking-widest px-3 py-1 rounded-full border border-white/5 bg-white/5">Coaching + Gym Access</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <template x-for="bundle in [
                            {id: '1_week_package', title: '1 Week', price: 850, desc: 'Quick start package', icon: 'bolt'},
                            {id: '2_weeks_package', title: '2 Weeks', price: 1700, desc: 'Intensive fortnight', recommended: true, icon: 'local_fire_department'},
                            {id: '1_month_package', title: '1 Month', price: 3500, desc: 'Full transformation', icon: 'trophy'}
                        ]">
                            <div class="relative group overflow-hidden rounded-2xl transition-all duration-300"
                                 :class="bundle.recommended ? 'bg-gradient-to-b from-stone-800 to-stone-900 ring-1 ring-orange-500/50 shadow-xl shadow-orange-900/10 scale-[1.02]' : 'bg-stone-900/40 border border-white/5 hover:bg-stone-800/60'">
                                
                                <div x-show="bundle.recommended" class="absolute top-0 right-0">
                                    <div class="bg-orange-600 text-white text-[10px] font-bold px-3 py-1 rounded-bl-xl uppercase tracking-wider shadow-lg">Best Value</div>
                                </div>

                                <div class="p-6 flex flex-col h-full relative z-10">
                                    <div class="flex justify-between items-start mb-4">
                                        <div>
                                            <h4 class="text-lg font-bold text-white group-hover:text-orange-400 transition-colors" x-text="bundle.title"></h4>
                                            <p class="text-stone-400 text-xs" x-text="bundle.desc"></p>
                                        </div>
                                        <span class="material-symbols-outlined text-stone-600 group-hover:text-stone-400 transition-colors" x-text="bundle.icon || 'star'"></span>
                                    </div>
                                    
                                    <div class="mb-6 flex items-baseline gap-1">
                                        <span class="text-sm text-stone-500">₱</span>
                                        <span class="text-3xl font-bold text-white tracking-tight" x-text="bundle.price.toLocaleString()"></span>
                                    </div>

                                    <div class="mt-auto">
                                        <template x-if="hasPendingPaymentForPlan(bundle.id)">
                                            <button disabled class="w-full py-2.5 rounded-lg bg-yellow-500/10 text-yellow-500 border border-yellow-500/20 text-sm font-bold cursor-not-allowed flex items-center justify-center gap-2">
                                                <span class="material-symbols-outlined text-sm animate-spin">sync</span> Processing
                                            </button>
                                        </template>
                                        <template x-if="!hasPendingPaymentForPlan(bundle.id)">
                                            <button @click="openPaymentModal(bundle.id, bundle.title + ' Package', isStudentDiscountActive ? getDiscountedPrice(bundle.price) : bundle.price)"
                                                :disabled="isSubmittingPayment"
                                                class="w-full py-2.5 rounded-lg text-sm font-bold transition-all duration-300 border"
                                                :class="bundle.recommended ? 'bg-orange-600 hover:bg-orange-500 text-white border-transparent shadow-lg shadow-orange-900/30 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-orange-600' : 'bg-transparent border-white/10 text-stone-300 hover:bg-white/5 hover:text-white hover:border-white/30 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-transparent'">
                                                Select Bundle
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

            </div>
        </div>
    </div>
</section>