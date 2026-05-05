<section x-show="currentView==='last_transaction'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="flex-1 p-4 md:p-8 flex flex-col h-full overflow-y-auto scrollbar-hide relative" x-cloak>

    <!-- Ambient Background -->
    <div class="fixed inset-0 pointer-events-none z-0">
        <div class="absolute top-[10%] right-[20%] w-[500px] h-[500px] bg-emerald-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
        <div class="absolute bottom-[10%] left-[10%] w-[600px] h-[600px] bg-blue-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
    </div>

    <!-- Header -->
    <header class="flex flex-col md:flex-row justify-between items-end mb-8 flex-shrink-0 relative z-10 gap-4">
        <div>
            <h2 class="text-4xl font-black text-white tracking-tight drop-shadow-md">Transaction History</h2>
            <p class="text-stone-400 font-medium mt-1">Track your payments and membership status.</p>
        </div>
        
        <div class="flex gap-3">
             <button class="flex items-center gap-2 px-4 py-2.5 bg-[#0a0a0a]/60 border border-white/10 rounded-xl hover:bg-white/5 transition-all text-xs font-bold text-stone-300 uppercase tracking-wider backdrop-blur-md">
                <span class="material-symbols-outlined text-lg">download</span>
                Export CSV
            </button>
        </div>
    </header>

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8 relative z-10">
        <div class="bg-[#0a0a0a]/60 backdrop-blur-xl border border-white/10 rounded-[2rem] p-5 flex items-center gap-4 shadow-lg group hover:border-emerald-500/30 transition-colors">
            <div class="w-12 h-12 rounded-2xl bg-emerald-500/10 flex items-center justify-center text-emerald-500 border border-emerald-500/10 group-hover:scale-110 transition-transform">
                <span class="material-symbols-outlined">payments</span>
            </div>
            <div>
                <p class="text-[10px] font-bold text-stone-500 uppercase tracking-widest">Total Spent</p>
                <p class="text-2xl font-black text-white mt-0.5">₱<span x-text="payments.reduce((acc, curr) => acc + parseFloat(curr.amount), 0).toFixed(0)">0</span></p>
            </div>
        </div>

        <div class="bg-[#0a0a0a]/60 backdrop-blur-xl border border-white/10 rounded-[2rem] p-5 flex items-center gap-4 shadow-lg group hover:border-blue-500/30 transition-colors">
            <div class="w-12 h-12 rounded-2xl bg-blue-500/10 flex items-center justify-center text-blue-500 border border-blue-500/10 group-hover:scale-110 transition-transform">
                <span class="material-symbols-outlined">receipt_long</span>
            </div>
            <div>
                <p class="text-[10px] font-bold text-stone-500 uppercase tracking-widest">Transactions</p>
                <p class="text-2xl font-black text-white mt-0.5" x-text="payments.length"></p>
            </div>
        </div>

        <div class="bg-[#0a0a0a]/60 backdrop-blur-xl border border-white/10 rounded-[2rem] p-5 flex items-center gap-4 shadow-lg group hover:border-orange-500/30 transition-colors">
            <div class="w-12 h-12 rounded-2xl bg-orange-500/10 flex items-center justify-center text-orange-500 border border-orange-500/10 group-hover:scale-110 transition-transform">
                <span class="material-symbols-outlined">stars</span>
            </div>
            <div>
                <p class="text-[10px] font-bold text-stone-500 uppercase tracking-widest">Current Plan</p>
                <p class="text-lg font-black text-white mt-0.5 truncate" x-text="profile.membershipType || 'None'"></p>
            </div>
        </div>
    </div>

    <!-- Content Card -->
    <div class="relative z-10 flex-1 bg-[#0a0a0a]/60 backdrop-blur-xl rounded-[2.5rem] border border-white/10 shadow-[0_8px_32px_0_rgba(0,0,0,0.5)] overflow-hidden flex flex-col">
        
        <!-- Toolbar -->
        <div class="p-6 border-b border-white/5 flex flex-col md:flex-row justify-between items-center gap-4">
            <div class="relative w-full md:w-72 group">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-stone-500 group-focus-within:text-white transition-colors">search</span>
                <input type="text" placeholder="Search transactions..." 
                       class="w-full bg-[#151515] border border-white/5 rounded-xl pl-12 pr-4 py-2.5 text-sm text-white placeholder-stone-600 focus:outline-none focus:border-white/20 transition-all font-medium">
            </div>
            
            <div class="flex items-center gap-2 w-full md:w-auto overflow-x-auto scrollbar-hide">
                <button class="px-4 py-2 rounded-xl bg-white/10 text-white text-xs font-bold border border-white/10">All</button>
                <button class="px-4 py-2 rounded-xl bg-transparent text-stone-500 hover:text-white hover:bg-white/5 text-xs font-bold border border-transparent transition-all">Completed</button>
                <button class="px-4 py-2 rounded-xl bg-transparent text-stone-500 hover:text-white hover:bg-white/5 text-xs font-bold border border-transparent transition-all">Pending</button>
            </div>
        </div>

        <template x-if="payments.length > 0">
            <div class="overflow-x-auto flex-1">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-white/[0.02] border-b border-white/5 text-xs font-bold text-stone-500 uppercase tracking-widest">
                        <tr>
                            <th class="py-5 px-6 md:px-8">Plan / Item</th>
                            <th class="py-5 px-6">Amount</th>
                            <th class="py-5 px-6">Status</th>
                            <th class="py-5 px-6">Date</th>
                            <th class="py-5 px-6 md:px-8 text-right">Invoice</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <template x-for="payment in payments" :key="payment.id">
                            <tr class="group hover:bg-white/[0.02] transition-colors duration-200">
                                <td class="py-5 px-6 md:px-8">
                                    <div class="flex items-center gap-4">
                                        <div class="w-10 h-10 rounded-2xl flex items-center justify-center text-white shadow-inner transition-all group-hover:scale-110"
                                             :class="{
                                                'bg-gradient-to-br from-orange-500 to-amber-500': payment.plan.includes('Personal'),
                                                'bg-gradient-to-br from-blue-500 to-indigo-500': payment.plan.includes('Membership'),
                                                'bg-gradient-to-br from-stone-700 to-stone-600': !payment.plan.includes('Personal') && !payment.plan.includes('Membership')
                                             }">
                                            <span class="material-symbols-outlined text-lg" x-text="payment.plan.includes('Personal') ? 'fitness_center' : 'card_membership'"></span>
                                        </div>
                                        <div>
                                            <p class="font-bold text-white text-sm" x-text="payment.plan"></p>
                                            <p class="text-[10px] text-stone-500 font-mono tracking-wide" x-text="'ID: #' + (payment.id || 'N/A').toString().padStart(6, '0')"></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-5 px-6">
                                    <span class="font-mono font-bold text-white text-base tracking-tight" x-text="'₱' + parseFloat(payment.amount).toFixed(2)"></span>
                                </td>
                                <td class="py-5 px-6">
                                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border shadow-sm backdrop-blur-md" 
                                         :class="{
                                            'bg-emerald-500/10 text-emerald-400 border-emerald-500/20': payment.payment_status === 'Completed',
                                            'bg-amber-500/10 text-amber-400 border-amber-500/20': payment.payment_status === 'Pending' || payment.payment_status === 'Pending Confirmation',
                                            'bg-red-500/10 text-red-400 border-red-500/20': payment.payment_status === 'Failed'
                                         }">
                                        <span class="w-1.5 h-1.5 rounded-full" 
                                              :class="{
                                                'bg-emerald-400 shadow-[0_0_5px_rgba(16,185,129,0.5)]': payment.payment_status === 'Completed',
                                                'bg-amber-400 animate-pulse shadow-[0_0_5px_rgba(251,191,36,0.5)]': payment.payment_status === 'Pending' || payment.payment_status === 'Pending Confirmation',
                                                'bg-red-400': payment.payment_status === 'Failed'
                                              }"></span>
                                        <span x-text="payment.payment_status === 'Pending Confirmation' ? 'Verifying' : payment.payment_status"></span>
                                    </div>
                                </td>
                                <td class="py-5 px-6">
                                    <div class="flex flex-col">
                                        <span class="text-sm font-medium text-stone-300" x-text="new Date(payment.created_at).toLocaleDateString(undefined, {month:'short', day:'numeric', year:'numeric'})"></span>
                                        <span class="text-[10px] text-stone-600 font-mono" x-text="new Date(payment.created_at).toLocaleTimeString(undefined, {hour:'2-digit', minute:'2-digit'})"></span>
                                    </div>
                                </td>
                                <td class="py-5 px-6 md:px-8 text-right">
                                    <button class="p-2 rounded-xl hover:bg-white/10 text-stone-500 hover:text-white transition-all group/btn" title="Download Invoice">
                                        <span class="material-symbols-outlined text-xl group-hover/btn:scale-110 transition-transform">download_for_offline</span>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination Footer -->
            <div class="p-4 border-t border-white/5 flex justify-between items-center bg-[#0a0a0a]/30">
                <p class="text-xs text-stone-500 font-medium">Showing <span class="text-white" x-text="payments.length"></span> transactions</p>
                <div class="flex gap-2">
                    <button class="w-8 h-8 rounded-lg border border-white/5 flex items-center justify-center text-stone-500 hover:bg-white/5 hover:text-white transition-all disabled:opacity-30 disabled:cursor-not-allowed" disabled>
                        <span class="material-symbols-outlined text-sm">chevron_left</span>
                    </button>
                    <button class="w-8 h-8 rounded-lg border border-white/5 flex items-center justify-center text-stone-500 hover:bg-white/5 hover:text-white transition-all disabled:opacity-30 disabled:cursor-not-allowed" disabled>
                        <span class="material-symbols-outlined text-sm">chevron_right</span>
                    </button>
                </div>
            </div>
        </template>

        <template x-if="payments.length === 0">
            <div class="flex-1 flex flex-col items-center justify-center p-12 text-center">
                <div class="w-24 h-24 bg-gradient-to-br from-stone-800 to-black rounded-[2.5rem] flex items-center justify-center mb-6 border border-white/5 shadow-2xl relative group">
                    <div class="absolute inset-0 bg-emerald-500/10 blur-xl opacity-0 group-hover:opacity-100 transition-opacity rounded-[2.5rem]"></div>
                    <span class="material-symbols-outlined text-5xl text-stone-600 group-hover:text-stone-400 transition-colors relative z-10">receipt</span>
                </div>
                <h3 class="text-xl font-bold text-white mb-2">No Transactions Yet</h3>
                <p class="text-stone-500 max-w-xs text-sm leading-relaxed">Your payment history will appear here once you subscribe to a membership plan.</p>
                <button @click="setView('membership')" class="mt-8 px-6 py-3 rounded-xl bg-white/5 hover:bg-white/10 text-white text-xs font-bold border border-white/5 hover:border-white/10 transition-all flex items-center gap-2 group">
                    View Membership Plans
                    <span class="material-symbols-outlined text-base group-hover:translate-x-1 transition-transform">arrow_forward</span>
                </button>
            </div>
        </template>
    </div>
</section>