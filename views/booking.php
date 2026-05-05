<section x-show="currentView === 'booking'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         class="pb-20 relative" x-cloak>

    <!-- Decorative background elements (Darker & Deeper) -->
    <div class="absolute top-0 left-0 w-full h-full overflow-hidden pointer-events-none z-0">
        <div class="absolute top-[-10%] left-[-10%] w-[500px] h-[500px] bg-orange-900/20 rounded-full blur-[150px] mix-blend-screen"></div>
        <div class="absolute bottom-[-10%] right-[-10%] w-[600px] h-[600px] bg-[#0a0a0a] rounded-full blur-[150px]"></div>
        <!-- Subtle noise texture overlay -->
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0MDAiIGhlaWdodD0iNDAwIj48ZmlsdGVyIGlkPSJhIj48ZmVUdXJidWxlbmNlIGJhc2VGcmVxdWVuY3k9Ii44IiBudW1PY3RhdmVzPSI0IiBzdGl0Y2hUaWxlcz0ic3RpdGNoIiByZXN1bHQ9Im5vaXNlIi8+PGZlQ29sb3JNYXRyaXggdHlwZT0ic2F0dXJhdGUiIHZhbHVlPSIwIi8+PGZlQ29tcG9uZW50VHJhbnNmZXI+PGZlRnVuY1IgdHlwZT0ibGluZWFyIiBzbG9wZT0iLjEiLz48ZmVGdW5jRyB0eXBlPSJsaW5lYXIiIHNsb3BlPSIuMSIvPjxmZUZ1bmNCIHR5cGU9ImxpbmVhciIgc2xvcGU9Ii4xIi8+PC9mZUNvbXBvbmVudFRyYW5zZmVyPjxmZUJsZW5kIGluMj0iU291cmNlR3JhcGhpYyIgbW9kZT0ic29mdC1saWdodCIvPjwvZmlsdGVyPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbHRlcj0idXJsKCNhKSIvPjwvc3ZnPg==')] opacity-20 mix-blend-overlay"></div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-8 relative z-10">
        
        <!-- Main Form Area -->
        <div class="xl:col-span-8">
            <div class="p-6 md:p-10 rounded-[2rem] border border-white/5 shadow-[0_8px_32px_0_rgba(0,0,0,0.5)] bg-gradient-to-br from-white/5 via-black/50 to-black/80 backdrop-blur-[50px]">
                <div class="mb-10">
                    <h3 class="text-4xl font-black text-white tracking-tight drop-shadow-sm">Book Session</h3>
                    <p class="text-stone-400 mt-2 font-medium">Customize your training experience.</p>
                </div>

                <form @submit.prevent="showBookingConfirmModal = true" class="relative">
                    <!-- Vertical Connector Line (More subtle) -->
                    <div class="absolute left-[11px] top-4 bottom-20 w-px bg-gradient-to-b from-orange-600/50 via-stone-800/50 to-transparent z-0"></div>

                    <!-- Step 1: Service -->
                    <div class="relative z-10 pl-12 mb-12">
                        <div class="absolute left-0 top-0 w-6 h-6 rounded-full bg-[#0a0a0a] border border-orange-500 text-orange-500 flex items-center justify-center text-[10px] font-bold shadow-[0_0_10px_rgba(249,115,22,0.2)]">1</div>
                        
                        <label class="text-sm font-bold text-stone-300 uppercase tracking-wider mb-5 block">Service Type</label>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <template x-for="type in ['Personal Training', 'Cardio Service', 'Strength Training']">
                                <label class="cursor-pointer group relative">
                                    <input type="radio" x-model="booking.service_type" :value="type" class="hidden">
                                    <div class="h-full p-5 rounded-2xl border transition-all duration-500 flex flex-col items-center text-center gap-3 relative overflow-hidden group-hover:-translate-y-1"
                                         :class="booking.service_type === type ? 'bg-gradient-to-br from-orange-900/50 via-black to-black border-orange-500/50 shadow-[inset_0_0_20px_rgba(234,88,12,0.1)]' : 'bg-gradient-to-b from-white/5 to-transparent border-white/5 hover:border-white/10 hover:from-white/10'">
                                        
                                        <!-- Active Glow (Darker) -->
                                        <div x-show="booking.service_type === type" class="absolute inset-0 bg-orange-600/10 blur-2xl mix-blend-overlay"></div>
                                        
                                        <span class="material-symbols-outlined text-4xl relative z-10 transition-colors duration-300" 
                                              :class="booking.service_type === type ? 'text-orange-400 scale-110 drop-shadow-[0_0_10px_rgba(249,115,22,0.5)]' : 'text-stone-600 group-hover:text-stone-400'"
                                              x-text="type === 'Personal Training' ? 'fitness_center' : (type === 'Cardio Service' ? 'directions_run' : 'sports_gymnastics')"></span>
                                        <span class="font-bold text-sm relative z-10 transition-colors duration-300" :class="booking.service_type === type ? 'text-white' : 'text-stone-500 group-hover:text-stone-300'" x-text="type"></span>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <!-- Step 2: Packages -->
                    <div class="relative z-10 pl-12 mb-12">
                        <div class="absolute left-0 top-0 w-6 h-6 rounded-full bg-[#0a0a0a] border border-stone-700 group-focus-within:border-orange-500 text-stone-500 flex items-center justify-center text-[10px] font-bold">2</div>

                        <div class="flex items-center justify-between mb-5">
                            <label class="text-sm font-bold text-stone-300 uppercase tracking-wider block">Select Package</label>
                            
                            <template x-if="isStudentDiscountActive">
                                <div class="bg-emerald-950/30 border border-emerald-500/20 rounded-full px-3 py-1 flex items-center gap-2">
                                    <span class="material-symbols-outlined text-emerald-400 text-sm">verified</span>
                                    <p class="text-xs text-emerald-400 font-bold tracking-wide">STUDENT <span x-text="(STUDENT_DISCOUNT_PERCENTAGE * 100).toFixed(0)"></span>% OFF</p>
                                </div>
                            </template>
                        </div>

                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <template x-for="pkg in packages" :key="pkg.id">
                                <label @click="updateBookingPackage(pkg)" class="cursor-pointer group relative">
                                    <input type="radio" name="booking_package" :value="pkg.id" x-model="booking.package" class="hidden" />
                                    <div class="p-4 rounded-2xl border transition-all duration-500 text-center h-full flex flex-col justify-center relative overflow-hidden group-hover:scale-[1.02]"
                                         :class="booking.package === pkg.id ? 'bg-gradient-to-br from-orange-900/50 via-black to-black border-orange-500/50 shadow-[inset_0_0_20px_rgba(234,88,12,0.1)]' : 'bg-gradient-to-b from-white/5 to-transparent border-white/5 hover:border-white/10 hover:from-white/10'">
                                        <div class="absolute inset-0 blur-xl group-hover:bg-teal-500/20 transition-all duration-500 pointer-events-none"></div>
                                        <div x-show="booking.package === pkg.id" class="absolute inset-0 bg-orange-600/10 blur-2xl mix-blend-overlay"></div>
                                        
                                        <!-- Decorative corner ribbon (Darker) -->
                                        <div x-show="booking.package === pkg.id" class="absolute -top-4 -right-4 w-12 h-12 bg-orange-600/80 rotate-45 blur-[1px]"></div>

                                        <p class="font-bold text-white mb-2 text-sm leading-tight relative z-10" x-text="pkg.name"></p>
                                        <div class="flex flex-col items-center mt-auto relative z-10">
                                            <span class="text-sm font-semibold transition-colors duration-300" :class="{'line-through text-stone-700 text-xs': isStudentDiscountActive, 'text-orange-400': !isStudentDiscountActive}" x-text="'₱' + pkg.price.toFixed(0)"></span>
                                            <span x-show="isStudentDiscountActive" class="text-base font-black text-emerald-400" x-text="'₱' + getDiscountedPrice(pkg.price).toFixed(0)"></span>
                                        </div>
                                    </div>
                                </label>
                            </template>
                        </div>
                    </div>

                    <!-- Step 3: Details -->
                    <div class="relative z-10 pl-12 mb-12">
                        <div class="absolute left-0 top-0 w-6 h-6 rounded-full bg-[#0a0a0a] border border-stone-700 text-stone-500 flex items-center justify-center text-[10px] font-bold">3</div>
                        <label class="text-sm font-bold text-stone-300 uppercase tracking-wider mb-5 block">Session Details</label>

                        <div class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Trainer Select (Darker Input) -->
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold text-stone-500 uppercase ml-1">Trainer</label>
                                    <div class="relative group">
                                        <select id="trainer" x-model="booking.trainer_id" required 
                                                class="w-full bg-[#0a0a0a]/80 border border-white/5 text-white text-sm rounded-xl px-4 py-4 appearance-none focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 outline-none transition-all cursor-pointer hover:border-white/10 focus:bg-black">
                                            <option value="" disabled class="text-stone-500">Select your coach</option>
                                            <template x-for="trainer in trainers" :key="trainer.id">
                                                <option :value="trainer.id" x-text="trainer.name" class="bg-stone-900 text-white"></option>
                                            </template>
                                        </select>
                                        <span class="material-symbols-outlined absolute right-4 top-1/2 -translate-y-1/2 text-stone-600 pointer-events-none group-hover:text-orange-500 transition-colors">expand_circle_down</span>
                                    </div>
                                </div>

                                <!-- Date & Time (Darker Inputs) -->
                                <div class="space-y-2">
                                    <label class="text-xs font-semibold text-stone-500 uppercase ml-1">Schedule</label>
                                    <div class="flex gap-3">
                                        <div class="relative flex-1 group">
                                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-600 text-lg group-hover:text-orange-500 transition-colors z-10">calendar_month</span>
                                            <input type="date" x-model="booking.date" :min="new Date().toISOString().split('T')[0]" required 
                                                class="w-full bg-[#0a0a0a]/80 border border-white/5 text-white text-sm rounded-xl pl-10 pr-4 py-4 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 outline-none transition-all [color-scheme:dark] hover:border-white/10 focus:bg-black relative z-0">
                                        </div>
                                        <div class="relative w-36 group">
                                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-stone-600 text-lg group-hover:text-orange-500 transition-colors z-10">schedule</span>
                                            <input type="time" x-model="booking.time" required 
                                                class="w-full bg-[#0a0a0a]/80 border border-white/5 text-white text-sm rounded-xl pl-10 pr-4 py-4 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 outline-none transition-all [color-scheme:dark] hover:border-white/10 focus:bg-black relative z-0">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Notes (Darker Textarea) -->
                            <div class="space-y-2">
                                <label class="text-xs font-semibold text-stone-500 uppercase ml-1">Additional Notes</label>
                                <div class="relative">
                                    <textarea x-model="booking.notes" rows="2" 
                                        class="w-full bg-[#0a0a0a]/80 border border-white/5 text-white text-sm rounded-xl px-4 py-3 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 outline-none transition-all resize-none placeholder-stone-700 hover:border-white/10 focus:bg-black"
                                        placeholder="Any specific goals, injuries, or preferences?"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 4: Payment -->
                    <div class="relative z-10 pl-12">
                        <div class="absolute left-0 top-0 w-6 h-6 rounded-full bg-[#0a0a0a] border border-stone-700 text-stone-500 flex items-center justify-center text-[10px] font-bold">4</div>
                        <label class="text-sm font-bold text-stone-300 uppercase tracking-wider mb-5 block">Payment Verification</label>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                            <div class="space-y-4">
                                <div class="relative group">
                                        <input type="text" x-model="paymentForm.gcashName" placeholder=" "
                                        class="block w-full px-4 pt-6 pb-2 text-sm text-white bg-[#0a0a0a]/80 border border-white/5 rounded-xl focus:outline-none focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 peer hover:border-white/10 focus:bg-black transition-all" />
                                    <label class="absolute text-sm text-stone-500 duration-300 transform -translate-y-3 scale-75 top-4 z-10 origin-[0] left-4 peer-placeholder-shown:scale-100 peer-placeholder-shown:translate-y-0 peer-focus:scale-75 peer-focus:-translate-y-3 peer-focus:text-orange-500 peer-focus:font-semibold">
                                        GCash Name
                                    </label>
                                </div>
                                <div class="relative group">
                                    <input type="tel" x-model="paymentForm.phone" required placeholder=" "
                                        class="block w-full px-4 pt-6 pb-2 text-sm text-white bg-[#0a0a0a]/80 border border-white/5 rounded-xl focus:outline-none focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 peer hover:border-white/10 focus:bg-black transition-all" />
                                    <label class="absolute text-sm text-stone-500 duration-300 transform -translate-y-3 scale-75 top-4 z-10 origin-[0] left-4 peer-placeholder-shown:scale-100 peer-placeholder-shown:translate-y-0 peer-focus:scale-75 peer-focus:-translate-y-3 peer-focus:text-orange-500 peer-focus:font-semibold">
                                        GCash Number
                                    </label>
                                </div>
                                <div class="relative group">
                                    <input type="text" x-model="paymentForm.gcashReference" @input="formatGcashReference()" required placeholder=" "
                                        class="block w-full px-4 pt-6 pb-2 text-sm text-white bg-[#0a0a0a]/80 border border-white/5 rounded-xl focus:outline-none focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 peer font-mono hover:border-white/10 focus:bg-black transition-all" />
                                    <label class="absolute text-sm text-stone-500 duration-300 transform -translate-y-3 scale-75 top-4 z-10 origin-[0] left-4 peer-placeholder-shown:scale-100 peer-placeholder-shown:translate-y-0 peer-focus:scale-75 peer-focus:-translate-y-3 peer-focus:text-orange-500 peer-focus:font-semibold">
                                        Reference Number
                                    </label>
                                </div>
                            </div>

                            <!-- Upload Area (Darker) -->
                            <div class="h-full min-h-[160px] bg-black/40 rounded-2xl border-2 border-dashed border-white/5 hover:border-orange-500/30 hover:bg-black/60 transition-all group relative overflow-hidden">
                                <template x-if="!paymentForm.proofOfPaymentPreview">
                                    <div class="cursor-pointer flex flex-col items-center justify-center h-full w-full p-6" @click="$refs.popInput.click()">
                                        <div class="w-14 h-14 bg-[#111] rounded-full flex items-center justify-center mb-3 group-hover:scale-110 group-hover:bg-orange-500/10 transition-all duration-300 border border-white/5">
                                            <span class="material-symbols-outlined text-stone-600 group-hover:text-orange-400 transition-colors">add_a_photo</span>
                                        </div>
                                        <p class="text-sm font-bold text-stone-400 group-hover:text-white transition-colors">Upload Screenshot</p>
                                        <p class="text-xs text-stone-600 mt-1">Tap to browse files</p>
                                    </div>
                                </template>
                                
                                <template x-if="paymentForm.proofOfPaymentPreview">
                                    <div class="absolute inset-0 flex flex-col items-center justify-center bg-black/80 backdrop-blur-md p-4">
                                        <div class="relative group/preview">
                                            <img :src="paymentForm.proofOfPaymentPreview" class="h-32 rounded-lg border border-white/10 shadow-2xl">
                                            <div class="absolute inset-0 bg-black/20 group-hover/preview:bg-transparent transition-colors rounded-lg"></div>
                                            <button @click="removeProofOfPayment()" type="button" class="absolute -top-3 -right-3 bg-[#111] text-stone-400 rounded-full p-1.5 shadow-lg border border-white/10 hover:bg-red-900/80 hover:text-white hover:border-red-500/50 transition-all z-20">
                                                <span class="material-symbols-outlined text-xs font-bold block">close</span>
                                            </button>
                                        </div>
                                        
                                        <!-- Validation Status -->
                                        <div class="mt-4 flex items-center gap-2 text-xs font-bold bg-[#0a0a0a] px-4 py-2 rounded-full border border-white/5 shadow-sm">
                                            <div x-show="isValidatingProof" class="flex items-center gap-2 text-orange-400">
                                                <span class="w-2 h-2 rounded-full bg-orange-400 animate-pulse shadow-[0_0_8px_rgba(249,115,22,0.5)]"></span>
                                                <span x-text="'Scanning... ' + validationProgress + '%'"></span>
                                            </div>
                                            <div x-show="isProofValidated" class="flex items-center gap-2 text-emerald-400">
                                                <span class="material-symbols-outlined text-base">check_circle</span>
                                                <span>Validated</span>
                                            </div>
                                            <div x-show="errors.proofOfPayment" class="flex items-center gap-2 text-red-400">
                                                <span class="material-symbols-outlined text-base">warning</span>
                                                <span x-text="errors.proofOfPayment"></span>
                                            </div>
                                            <div x-show="errors.gcashName" class="flex items-center gap-2 text-red-400">
                                                <span class="material-symbols-outlined text-base">warning</span>
                                                <span x-text="errors.gcashName"></span>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <input type="file" x-ref="popInput" @change="handleProofOfPaymentChange($event)" accept="image/*" class="hidden">
                            </div>
                        </div>

                        <!-- Action Button -->
                        <div class="pt-6 border-t border-white/5 flex justify-end">
                            <template x-if="workouts.some(w => w.status === 'Pending' || w.status === 'Pending Confirmation')">
                                <button disabled class="w-full md:w-auto px-8 py-4 bg-[#111] text-stone-600 font-bold rounded-xl border border-white/5 cursor-not-allowed flex items-center justify-center gap-3">
                                    <span class="material-symbols-outlined">hourglass_empty</span>
                                    <span>Waiting for confirmation...</span>
                                </button>
                            </template>
                            <template x-if="!workouts.some(w => w.status === 'Pending' || w.status === 'Pending Confirmation')">
                                <button type="submit" 
                                    class="w-full md:w-auto px-10 py-4 bg-gradient-to-r from-orange-700 via-orange-600 to-orange-500 hover:from-orange-600 hover:to-orange-400 text-white font-bold text-lg rounded-xl shadow-[0_0_30px_-10px_rgba(234,88,12,0.5)] hover:scale-[1.02] hover:shadow-[0_0_40px_-10px_rgba(234,88,12,0.7)] transition-all duration-300 flex items-center justify-center gap-2 relative overflow-hidden group">
                                    <div class="absolute inset-0 bg-white/20 skew-x-12 -translate-x-full group-hover:translate-x-[200%] transition-transform duration-700"></div>
                                    <span class="relative z-10">Confirm Booking</span>
                                    <span class="material-symbols-outlined relative z-10">arrow_forward</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Sticky Sidebar (Darker Glass) -->
        <div class="xl:col-span-4 space-y-6">
            <div class="sticky top-6 space-y-6">
                
                <!-- Receipt/Summary Card -->
                <div class="rounded-[2rem] border border-white/5 shadow-[0_8px_32px_0_rgba(0,0,0,0.5)] overflow-hidden relative bg-gradient-to-br from-white/5 via-black/60 to-black/90 backdrop-blur-[50px]">
                    <!-- Top decorative header -->
                    <div class="h-1 bg-gradient-to-r from-orange-700 via-orange-500 to-orange-700 w-full opacity-80"></div>
                    
                    <div class="p-8 text-center relative z-10">
                        <p class="text-xs font-bold text-stone-500 uppercase tracking-[0.2em] mb-4">Total Amount</p>
                        <div class="flex items-baseline justify-center gap-1 mb-8">
                            <span class="text-5xl font-black text-white tracking-tighter drop-shadow-sm" x-text="'₱' + booking.price.toFixed(0)"></span>
                            <span class="text-xl font-medium text-stone-600">.00</span>
                        </div>

                        <!-- QR Container (Darker) -->
                        <div class="bg-white/5 p-4 rounded-2xl mb-6 shadow-inner border border-white/5 mx-auto max-w-[220px] group relative">
                             <div class="absolute inset-0 bg-gradient-to-br from-orange-500/10 to-transparent opacity-0 group-hover:opacity-100 transition-opacity rounded-2xl"></div>
                            <div class="relative overflow-hidden rounded-xl">
                                <!-- Placeholder for QR - ensure your image has good contrast -->
                                <img src="img/gcash-qr.jpg" alt="Wallet QR" class="w-full h-auto opacity-90 group-hover:opacity-100 transition-all duration-300 grayscale-[30%] group-hover:grayscale-0">
                            </div>
                        </div>

                        <div class="bg-black/40 rounded-xl p-4 border border-white/5 backdrop-blur-md">
                            <p class="text-[10px] text-stone-500 uppercase tracking-wider mb-2">Send manually to</p>
                            <button type="button" @click="navigator.clipboard.writeText('09171234567'); showToast('Number copied!')" 
                                class="flex items-center justify-center gap-3 w-full group py-1">
                                <span class="text-xl font-mono font-bold text-stone-200 group-hover:text-orange-400 transition-colors">0917 123 4567</span>
                                <span class="material-symbols-outlined text-sm text-stone-600 group-hover:text-orange-400 transition-colors">content_copy</span>
                            </button>
                        </div>

                        <div class="mt-6 flex items-start gap-3 text-left bg-blue-950/20 p-4 rounded-lg border border-blue-500/10">
                            <span class="material-symbols-outlined text-blue-400/80 text-sm mt-0.5">info</span>
                            <p class="text-xs text-blue-300/70 leading-relaxed font-medium">Payment verification is automated. Please ensure your reference number is correct to avoid delays.</p>
                        </div>
                    </div>
                </div>

                <!-- Trainer Preview Card (Darker Glass) -->
                <template x-if="booking.trainer_id">
                    <div class="p-6 rounded-3xl border border-white/5 shadow-xl relative overflow-hidden bg-gradient-to-br from-white/5 via-black/60 to-black/90 backdrop-blur-[50px]" 
                         x-data="{ trainer: trainers.find(t => t.id == booking.trainer_id) }"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0 translate-y-4"
                         x-transition:enter-end="opacity-100 translate-y-0">
                        <div class="absolute top-0 right-0 p-4 opacity-[0.03]">
                            <span class="material-symbols-outlined text-7xl text-white">sports_martial_arts</span>
                        </div>
                        <h4 class="text-xs font-bold text-stone-500 uppercase tracking-wider mb-4">Your Coach</h4>
                        <div class="flex items-center gap-4 relative z-10">
                            <div class="relative group">
                                <img :src="trainer.picture || 'img/trainer-placeholder.jpg'" class="w-16 h-16 rounded-2xl object-cover border border-white/10 shadow-lg grayscale-[30%] group-hover:grayscale-0 transition-all">
                                <div class="absolute -bottom-1 -right-1 w-4 h-4 bg-emerald-500 rounded-full border-2 border-[#0a0a0a]"></div>
                            </div>
                            <div>
                                <p class="font-bold text-white text-lg leading-tight drop-shadow-sm" x-text="trainer.name"></p>
                                <span class="text-xs font-bold text-orange-400 bg-orange-950/30 px-2.5 py-1 rounded border border-orange-500/10 mt-1 inline-block tracking-wide" x-text="trainer.specialty || 'Coach'"></span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</section>

<!-- Lock Screen / Members Only (Much Darker) -->
<div x-show="currentView==='buddies' && profile.membershipStatus !== 'active'" class="flex-1 p-8 flex items-center justify-center h-full relative" x-cloak>
    <!-- Darker, more subtle background glow -->
    <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-orange-900/10 rounded-full blur-[150px] pointer-events-none mix-blend-screen"></div>

    <div class="rounded-[2.5rem] p-12 max-w-lg w-full text-center border border-white/5 shadow-2xl relative overflow-hidden backdrop-blur-[60px] bg-gradient-to-br from-white/5 via-black/80 to-black">
        <!-- Subtle noise texture overlay -->
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0MDAiIGhlaWdodD0iNDAwIj48ZmlsdGVyIGlkPSJhIj48ZmVUdXJidWxlbmNlIGJhc2VGcmVxdWVuY3k9Ii44IiBudW1PY3RhdmVzPSI0IiBzdGl0Y2hUaWxlcz0ic3RpdGNoIiByZXN1bHQ9Im5vaXNlIi8+PGZlQ29sb3JNYXRyaXggdHlwZT0ic2F0dXJhdGUiIHZhbHVlPSIwIi8+PGZlQ29tcG9uZW50VHJhbnNmZXI+PGZlRnVuY1IgdHlwZT0ibGluZWFyIiBzbG9wZT0iLjEiLz48ZmVGdW5jRyB0eXBlPSJsaW5lYXIiIHNsb3BlPSIuMSIvPjxmZUZ1bmNCIHR5cGU9ImxpbmVhciIgc2xvcGU9Ii4xIi8+PC9mZUNvbXBvbmVudFRyYW5zZmVyPjxmZUJsZW5kIGluMj0iU291cmNlR3JhcGhpYyIgbW9kZT0ic29mdC1saWdodCIvPjwvZmlsdGVyPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbHRlcj0idXJsKCNhKSIvPjwvc3ZnPg==')] opacity-10 mix-blend-overlay pointer-events-none"></div>

        <div class="relative z-10">
            <div class="w-24 h-24 rounded-[2rem] bg-gradient-to-br from-[#1a1a1a] to-black flex items-center justify-center mx-auto mb-8 shadow-[inset_0_1px_1px_rgba(255,255,255,0.05)] border border-white/5 relative group">
                <div class="absolute inset-0 rounded-[2rem] bg-orange-600/20 blur-2xl opacity-0 group-hover:opacity-100 transition-opacity duration-500"></div>
                <span class="material-symbols-outlined text-5xl text-orange-500 drop-shadow-[0_2px_10px_rgba(249,115,22,0.3)] relative z-10">lock</span>
            </div>
            
            <h3 class="text-3xl font-black text-white mb-4 tracking-tight drop-shadow-sm">Members Only Access</h3>
            <p class="text-stone-400 mb-10 leading-relaxed text-lg font-medium">Booking sessions and connecting with personal trainers is an exclusive perk for active members.</p>
            
            <button @click="setView('membership')" class="w-full bg-white text-black font-bold py-4 px-6 rounded-xl hover:bg-stone-200 hover:scale-[1.02] active:scale-[0.98] transition-all flex items-center justify-center gap-2 group shadow-lg">
                <span>View Membership Plans</span>
                <span class="material-symbols-outlined group-hover:translate-x-1 transition-transform">arrow_forward</span>
            </button>
        </div>
    </div>
</div>