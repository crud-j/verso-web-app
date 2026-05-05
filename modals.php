<?php
// views/modals.php
// This file centralizes all modals for the customer dashboard.
?>

<!-- Notification Detail Modal -->
<div x-show="showNotificationDetailModal" 
     class="fixed inset-0 z-[70] flex items-center justify-center p-4" 
     x-cloak>

    <!-- Backdrop -->
    <div x-show="showNotificationDetailModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-black/80 backdrop-blur-md"
         @click="showNotificationDetailModal = false"></div>

    <!-- Modal Card -->
    <div x-show="showNotificationDetailModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-95 translate-y-4"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 scale-95 translate-y-4"
         class="relative w-full max-w-md rounded-[2rem] border border-white/10 shadow-[0_0_50px_-10px_rgba(0,0,0,0.7)] bg-[#0a0a0a] overflow-hidden">
        
        <template x-if="selectedNotification">
            <div class="relative">
                <!-- Dynamic Ambient Glow based on type -->
                <div class="absolute top-0 inset-x-0 h-32 opacity-40 blur-[40px] pointer-events-none transition-colors duration-500"
                     :class="{
                        'bg-emerald-600': ['payment', 'membership_activated', 'booking_confirmed'].includes(selectedNotification.details?.type),
                        'bg-amber-600': ['booking_received', 'payment_submitted'].includes(selectedNotification.details?.type),
                        'bg-blue-600': ['buddy_request'].includes(selectedNotification.details?.type),
                        'bg-red-600': ['membership_revoked', 'system_alert'].includes(selectedNotification.details?.type),
                        'bg-stone-600': !selectedNotification.details?.type
                     }"></div>

                <!-- Header Content -->
                <div class="relative z-10 p-8 pb-4 text-center">
                    <!-- Icon Bubble -->
                    <div class="w-20 h-20 mx-auto rounded-2xl flex items-center justify-center mb-5 shadow-lg border border-white/10 backdrop-blur-xl relative group"
                         :class="{
                            'bg-emerald-500/10 text-emerald-400': ['payment', 'membership_activated', 'booking_confirmed'].includes(selectedNotification.details?.type),
                            'bg-amber-500/10 text-amber-400': ['booking_received', 'payment_submitted'].includes(selectedNotification.details?.type),
                            'bg-blue-500/10 text-blue-400': ['buddy_request'].includes(selectedNotification.details?.type),
                            'bg-red-500/10 text-red-400': ['membership_revoked', 'system_alert'].includes(selectedNotification.details?.type),
                            'bg-stone-800 text-stone-400': !selectedNotification.details?.type
                         }">
                         <!-- Inner ring for decoration -->
                         <div class="absolute inset-2 rounded-xl border opacity-20"
                              :class="{
                                'border-emerald-400': ['payment', 'membership_activated', 'booking_confirmed'].includes(selectedNotification.details?.type),
                                'border-amber-400': ['booking_received', 'payment_submitted'].includes(selectedNotification.details?.type),
                                'border-blue-400': ['buddy_request'].includes(selectedNotification.details?.type),
                                'border-red-400': ['membership_revoked', 'system_alert'].includes(selectedNotification.details?.type),
                                'border-stone-400': !selectedNotification.details?.type
                              }"></div>
                        <span class="material-symbols-outlined text-4xl drop-shadow-md" x-text="selectedNotification.icon || 'notifications'"></span>
                    </div>

                    <h3 class="text-2xl font-black text-white leading-tight mb-2" x-text="selectedNotification.details?.title || selectedNotification.title"></h3>
                    <p class="text-sm font-medium uppercase tracking-wider" 
                       :class="{
                            'text-emerald-400': ['payment', 'membership_activated', 'booking_confirmed'].includes(selectedNotification.details?.type),
                            'text-amber-400': ['booking_received', 'payment_submitted'].includes(selectedNotification.details?.type),
                            'text-blue-400': ['buddy_request'].includes(selectedNotification.details?.type),
                            'text-red-400': ['membership_revoked', 'system_alert'].includes(selectedNotification.details?.type),
                            'text-stone-500': !selectedNotification.details?.type
                       }" 
                       x-text="selectedNotification.details?.subtitle || selectedNotification.subtitle"></p>
                </div>

                <!-- Close Button (Absolute) -->
                <button @click="showNotificationDetailModal = false" class="absolute top-4 right-4 p-2 rounded-full bg-black/20 text-white/50 hover:bg-white/10 hover:text-white transition-all z-20">
                    <span class="material-symbols-outlined text-xl">close</span>
                </button>

                <!-- Scrollable Content Area -->
                <div class="p-6 relative z-10">
                    <div class="bg-white/[0.03] rounded-2xl border border-white/5 overflow-hidden">
                        
                        <!-- PAYMENT / MEMBERSHIP DETAILS -->
                        <template x-if="selectedNotification.details && ['payment', 'membership_activated', 'payment_submitted'].includes(selectedNotification.details.type)">
                            <div>
                                <!-- Invoice Header -->
                                <div class="p-5 border-b border-white/5 bg-black/20 flex justify-between items-center">
                                    <span class="text-xs text-stone-500 uppercase tracking-widest font-bold">Transaction Details</span>
                                    <span class="text-[10px] font-mono text-stone-600" x-text="selectedNotification.details.reference_no || 'REF-N/A'"></span>
                                </div>

                                <div class="p-5 space-y-4">
                                    <div class="flex justify-between items-end">
                                        <span class="text-stone-400 text-sm">Plan Purchased</span>
                                        <span class="text-white font-bold text-lg" x-text="selectedNotification.details.plan"></span>
                                    </div>
                                    <div class="flex justify-between items-end">
                                        <span class="text-stone-400 text-sm">Amount Paid</span>
                                        <div class="text-right">
                                            <span class="text-emerald-400 font-black text-xl" x-text="'₱' + selectedNotification.details.amount"></span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between items-center text-sm pt-2 border-t border-dashed border-white/10">
                                        <span class="text-stone-500">Method</span>
                                        <div class="flex items-center gap-2">
                                            <span class="material-symbols-outlined text-stone-400 text-base">credit_card</span>
                                            <span class="text-stone-300" x-text="selectedNotification.details.payment_method"></span>
                                        </div>
                                    </div>
                                    <div class="flex justify-between items-center text-sm">
                                        <span class="text-stone-500">Timestamp</span>
                                        <span class="text-stone-300" x-text="new Date(selectedNotification.time).toLocaleString(undefined, {dateStyle: 'medium', timeStyle: 'short'})"></span>
                                    </div>
                                </div>

                                <!-- Features List -->
                                <template x-if="selectedNotification.details.features && selectedNotification.details.features.length > 0">
                                    <div class="bg-emerald-500/5 p-5 border-t border-emerald-500/10">
                                        <h4 class="text-xs font-bold text-emerald-500 uppercase tracking-wider mb-3 flex items-center gap-2">
                                            <span class="material-symbols-outlined text-sm">lock_open</span>
                                            Unlocked Features
                                        </h4>
                                        <ul class="grid grid-cols-1 gap-2">
                                            <template x-for="feature in selectedNotification.details.features" :key="feature">
                                                <li class="flex items-start gap-3 text-sm group">
                                                    <div class="mt-0.5 min-w-[16px]">
                                                        <span class="material-symbols-outlined text-emerald-400 text-base group-hover:scale-110 transition-transform">check_circle</span>
                                                    </div>
                                                    <span class="text-stone-300 group-hover:text-white transition-colors" x-text="feature"></span>
                                                </li>
                                            </template>
                                        </ul>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <!-- BOOKING DETAILS -->
                        <template x-if="selectedNotification.details && ['booking_confirmed', 'booking_received'].includes(selectedNotification.details.type)">
                            <div class="p-6">
                                <div class="flex items-center gap-4 mb-6">
                                    <div class="w-12 h-12 rounded-full bg-stone-800 overflow-hidden border border-white/10">
                                        <!-- Placeholder avatar if no image provided -->
                                        <template x-if="selectedNotification.details.trainer_image">
                                            <img :src="selectedNotification.details.trainer_image" class="w-full h-full object-cover">
                                        </template>
                                        <template x-if="!selectedNotification.details.trainer_image">
                                            <div class="w-full h-full flex items-center justify-center text-stone-500">
                                                <span class="material-symbols-outlined">person</span>
                                            </div>
                                        </template>
                                    </div>
                                    <div>
                                        <p class="text-xs text-stone-500 uppercase">Trainer</p>
                                        <p class="text-white font-bold text-lg" x-text="selectedNotification.details.trainer_name || 'Assigned Coach'"></p>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div class="bg-black/40 p-3 rounded-xl border border-white/5 text-center">
                                        <span class="material-symbols-outlined text-orange-400 mb-1">calendar_today</span>
                                        <p class="text-xs text-stone-500">Date</p>
                                        <p class="text-white font-semibold text-sm" x-text="new Date(selectedNotification.details.date).toLocaleDateString()"></p>
                                    </div>
                                    <div class="bg-black/40 p-3 rounded-xl border border-white/5 text-center">
                                        <span class="material-symbols-outlined text-orange-400 mb-1">schedule</span>
                                        <p class="text-xs text-stone-500">Time</p>
                                        <p class="text-white font-semibold text-sm" x-text="selectedNotification.details.time"></p>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- BUDDY REQUEST -->
                        <template x-if="selectedNotification.details && selectedNotification.details.type === 'buddy_request'">
                            <div class="p-6 text-center">
                                <div class="w-20 h-20 rounded-full mx-auto mb-4 border-2 border-blue-500 p-1">
                                    <img :src="selectedNotification.details.avatar || 'img/default-avatar.png'" class="w-full h-full rounded-full object-cover">
                                </div>
                                <h4 class="text-lg font-bold text-white mb-1" x-text="selectedNotification.details.name"></h4>
                                <p class="text-sm text-stone-400 mb-6" x-text="selectedNotification.details.message || 'Wants to be your workout buddy!'"></p>
                                
                                <div class="flex gap-3">
                                    <button class="flex-1 py-3 rounded-xl bg-stone-800 text-stone-300 font-bold text-sm hover:bg-stone-700 transition-colors">Decline</button>
                                    <button class="flex-1 py-3 rounded-xl bg-blue-600 text-white font-bold text-sm hover:bg-blue-500 shadow-lg shadow-blue-900/30 transition-colors">Accept</button>
                                </div>
                            </div>
                        </template>

                        <!-- REFUND / MEMBERSHIP REVOKED DETAILS -->
                        <template x-if="selectedNotification.details && selectedNotification.details.type === 'membership_revoked'">
                            <div class="p-6 space-y-4">
                                <div class="bg-black/40 p-4 rounded-xl border border-white/5">
                                    <p class="text-xs text-stone-500 uppercase tracking-wider">Refund Amount</p>
                                    <p class="text-red-400 font-black text-2xl" x-text="'₱' + (selectedNotification.details.amount || '0.00')"></p>
                                </div>

                                <div class="bg-black/40 p-4 rounded-xl border border-white/5">
                                    <p class="text-xs text-stone-500 uppercase tracking-wider mb-1">Reason</p>
                                    <p class="text-stone-300 text-sm" x-text="selectedNotification.details.reason || 'No reason provided.'"></p>
                                </div>

                                <template x-if="selectedNotification.details.proof_url">
                                    <a :href="selectedNotification.details.proof_url" target="_blank" rel="noopener noreferrer"
                                       class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl bg-red-500/10 border border-red-500/30 text-red-300 hover:bg-red-500/20 hover:text-white transition-all font-bold text-sm">
                                        <span class="material-symbols-outlined text-base">receipt_long</span>
                                        View Proof of Refund
                                    </a>
                                </template>

                                <p class="text-xs text-stone-500 leading-relaxed">If you have concerns, please contact support and include this refund notification.</p>
                            </div>
                        </template>

                        <!-- GENERIC MESSAGE -->
                        <template x-if="!selectedNotification.details?.type || selectedNotification.details?.type === 'system_alert'">
                            <div class="p-6">
                                <p class="text-stone-300 text-sm leading-relaxed" x-text="selectedNotification.message || 'No additional details available.'"></p>
                            </div>
                        </template>
                    </div>

                    <div class="mt-6 text-center">
                        <button @click="showNotificationDetailModal = false" class="px-8 py-3 rounded-xl bg-[#1a1a1a] text-stone-400 text-sm font-bold border border-white/5 hover:bg-white/5 hover:text-white hover:border-white/10 transition-all">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>

<!-- Booking Confirmation Modal -->
<div x-show="showBookingConfirmModal" 
     class="fixed inset-0 z-[60] flex items-center justify-center p-4" 
     x-cloak>
    
    <!-- Backdrop with Blur -->
    <div x-show="showBookingConfirmModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-black/80 backdrop-blur-md"
         @click="showBookingConfirmModal = false"></div>

    <!-- Modal Content -->
    <div x-show="showBookingConfirmModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-95 translate-y-4"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
         x-transition:leave-end="opacity-0 scale-95 translate-y-4"
         class="relative w-full max-w-md rounded-[2.5rem] border border-white/10 shadow-[0_0_50px_-10px_rgba(0,0,0,0.7)] bg-[#0a0a0a] overflow-hidden">
        
        <!-- Top Glow -->
        <div class="absolute top-0 left-1/2 -translate-x-1/2 w-3/4 h-2 bg-gradient-to-r from-orange-600 to-orange-400 blur-[4px]"></div>
        <div class="absolute top-0 left-0 w-full h-32 bg-gradient-to-b from-white/5 to-transparent pointer-events-none"></div>

        <div class="p-8 relative z-10">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="w-16 h-16 rounded-2xl bg-gradient-to-br from-stone-800 to-black border border-white/10 flex items-center justify-center mx-auto mb-4 shadow-lg group">
                    <span class="material-symbols-outlined text-3xl text-orange-500 drop-shadow-[0_0_8px_rgba(249,115,22,0.5)]">receipt_long</span>
                </div>
                <h3 class="text-2xl font-black text-white tracking-tight">Confirm Booking</h3>
                <p class="text-xs text-stone-500 uppercase tracking-widest mt-2">Summary & Review</p>
            </div>

            <!-- Ticket / Receipt Card -->
            <div class="bg-white/[0.03] rounded-2xl border border-white/5 overflow-hidden">
                <!-- Price Section -->
                <div class="bg-black/40 p-6 text-center border-b border-white/5 border-dashed relative">
                    <div class="absolute -left-2 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-[#0a0a0a]"></div>
                    <div class="absolute -right-2 top-1/2 -translate-y-1/2 w-4 h-4 rounded-full bg-[#0a0a0a]"></div>
                    
                    <p class="text-stone-400 text-xs mb-1">Total Amount</p>
                    <div class="flex items-baseline justify-center gap-1">
                        <span class="text-3xl font-black text-white" x-text="'₱' + (booking.price || 0).toFixed(0)"></span>
                        <span class="text-lg font-medium text-stone-500">.00</span>
                    </div>
                </div>

                <!-- Details List -->
                <div class="p-6 space-y-4">
                    <!-- Session Info -->
                    <div class="space-y-3">
                        <div class="flex justify-between items-center group">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-stone-800 flex items-center justify-center text-stone-400">
                                    <span class="material-symbols-outlined text-sm">sports_gymnastics</span>
                                </div>
                                <span class="text-sm text-stone-400">Trainer</span>
                            </div>
                            <span class="font-bold text-white text-right" x-text="getTrainerName(booking.trainer_id)"></span>
                        </div>

                        <div class="flex justify-between items-center group">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-stone-800 flex items-center justify-center text-stone-400">
                                    <span class="material-symbols-outlined text-sm">event</span>
                                </div>
                                <span class="text-sm text-stone-400">Date</span>
                            </div>
                            <span class="font-bold text-white text-sm text-right" x-text="new Date(booking.date).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })"></span>
                        </div>

                        <div class="flex justify-between items-center group">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-lg bg-stone-800 flex items-center justify-center text-stone-400">
                                    <span class="material-symbols-outlined text-sm">schedule</span>
                                </div>
                                <span class="text-sm text-stone-400">Time</span>
                            </div>
                            <span class="font-bold text-white text-right" x-text="booking.time"></span>
                        </div>
                    </div>

                    <!-- Payment Info (Conditional) -->
                    <template x-if="paymentForm.gcashName || paymentForm.gcashReference">
                        <div class="pt-4 mt-4 border-t border-dashed border-white/10 space-y-3">
                            <p class="text-[10px] font-bold text-stone-500 uppercase tracking-wider mb-2">Payment Details</p>
                            
                            <div class="flex justify-between text-sm" x-show="paymentForm.gcashName">
                                <span class="text-stone-500">GCash Name</span>
                                <span class="text-stone-300 font-mono" x-text="paymentForm.gcashName"></span>
                            </div>
                            <div class="flex justify-between text-sm" x-show="paymentForm.phone">
                                <span class="text-stone-500">GCash Number</span>
                                <span class="text-stone-300 font-mono" x-text="paymentForm.phone"></span>
                            </div>
                            <div class="flex justify-between text-sm" x-show="paymentForm.gcashReference">
                                <span class="text-stone-500">Ref. No.</span>
                                <span class="text-orange-400 font-mono font-bold" x-text="paymentForm.gcashReference"></span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Actions -->
            <div class="mt-8 grid grid-cols-2 gap-4">
                <button @click="showBookingConfirmModal = false" 
                        class="px-6 py-3.5 rounded-xl text-sm font-bold bg-[#111] text-stone-400 border border-white/5 hover:bg-stone-800 hover:text-white transition-all">
                    Cancel
                </button>
                
                <button @click="initiateGcashPayment(getBookingPayload())"
                        :disabled="isSubmittingPayment" 
                        class="px-6 py-3.5 rounded-xl text-sm font-bold text-white bg-gradient-to-r from-orange-600 to-orange-500 shadow-lg shadow-orange-900/30 hover:scale-[1.02] hover:shadow-orange-900/50 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 transition-all flex items-center justify-center gap-2 relative overflow-hidden">
                    
                    <template x-if="isSubmittingPayment">
                        <div class="flex items-center gap-2">
                            <svg class="animate-spin h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>Processing</span>
                        </div>
                    </template>
                    
                    <template x-if="!isSubmittingPayment">
                        <div class="flex items-center gap-2">
                            <span>Confirm</span>
                            <span class="material-symbols-outlined text-lg">check_circle</span>
                        </div>
                    </template>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Clear All Notifications Confirm Modal -->
<div x-show="showConfirmClearModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm z-50 flex items-center justify-center p-4" x-transition x-cloak style="display: none;">
  <div @click.away="showConfirmClearModal = false" class="glassmorphism rounded-2xl w-full max-w-md p-8 text-center" x-show="showConfirmClearModal" x-transition>
    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-orange-500/20 mb-4">
      <span class="material-symbols-outlined text-4xl text-orange-400">warning</span>
    </div>
    <h3 class="text-2xl font-semibold text-stone-900 dark:text-white">Clear All Notifications?</h3>
    <p class="mt-2 text-stone-600 dark:text-stone-300">
      This action cannot be undone. All your notifications will be permanently deleted.
    </p>
    <div class="mt-8 flex justify-center gap-4">
      <button @click="showConfirmClearModal = false" class="px-6 py-2.5 rounded-full text-sm font-semibold bg-stone-100 dark:bg-stone-700/50 text-stone-800 dark:text-stone-200 hover:bg-stone-200 dark:hover:bg-stone-600/50 transition-colors">
        Cancel
      </button>
      <button @click="clearAllNotifications()" class="px-6 py-2.5 rounded-full text-sm font-semibold text-white orange-gradient-bg hover:opacity-90 transition-opacity">
        Confirm
      </button>
    </div>
  </div>
</div>

<!-- Gym Fees Modal -->
<div x-show="showGymFeesModal" x-transition class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm p-4" x-cloak>
  <div @click.away="showGymFeesModal = false" class="glassmorphism w-full max-w-3xl rounded-2xl p-8 border border-white/10 shadow-2xl shadow-black/50">
    <div class="flex justify-between items-center mb-6">
      <h3 class="text-2xl font-bold text-white">Choose a Gym Fee Tier</h3>
      <button @click="showGymFeesModal = false" class="p-2 rounded-full hover:bg-white/10">
        <span class="material-symbols-outlined">close</span>
      </button>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <template x-for="tier in gymFeeTiers" :key="tier.name">
        <!-- FIX: Call openPaymentModal directly with plan details -->
        <div @click="openPaymentModal(tier.id, tier.name, getDiscountedPrice(tier.raw_price))"
             class="p-4 rounded-lg cursor-pointer border-2 transition-all border-stone-700 bg-stone-900/50 hover:border-orange-500 hover:bg-orange-500/10">
            <h4 class="font-semibold text-white" x-text="tier.name"></h4>
            <p class="text-sm text-stone-400" x-text="tier.note"></p>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="text-lg font-bold text-white" :class="{'line-through text-stone-500': isStudentDiscountActive}" x-text="tier.price"></span>
                <span x-show="isStudentDiscountActive" class="text-lg font-bold text-green-400" x-text="'₱' + getDiscountedPrice(tier.raw_price).toFixed(2)"></span>
            </div>
        </div>
      </template>
    </div>
  </div>
</div>

<!-- PAYMENT MODAL -->
<div x-show="showPaymentModal" 
     x-transition:enter="transition ease-out duration-500" 
     x-transition:enter-start="opacity-0 backdrop-blur-none" 
     x-transition:enter-end="opacity-100 backdrop-blur-xl" 
     x-transition:leave="transition ease-in duration-300" 
     x-transition:leave-start="opacity-100 backdrop-blur-xl" 
     x-transition:leave-end="opacity-0 backdrop-blur-none" 
     @keydown.escape.window="showPaymentModal = false; currentPaymentStep = 1" 
     class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-6 font-sans" 
     x-cloak>

  <!-- 1. The Stage (Backdrop) -->
  <div class="absolute inset-0 bg-[#050505]/90">
     <!-- Atmospheric Lights -->
     <div class="absolute top-0 left-1/2 -translate-x-1/2 w-[800px] h-[400px] bg-orange-600/10 rounded-full blur-[120px] pointer-events-none"></div>
  </div>

  <!-- 2. The Modal Container -->
  <div @click.away="showPaymentModal = false; currentPaymentStep = 1" 
       class="relative w-full max-w-6xl h-[90vh] max-h-[800px] flex flex-col lg:flex-row overflow-hidden rounded-[2.5rem] shadow-2xl ring-1 ring-white/10 bg-[#0c0a09] isolate">
    
    <!-- Left Panel: Sidebar Summary -->
    <aside class="hidden lg:flex w-80 flex-col justify-between border-r border-white/5 bg-[#0c0a09] p-8 relative z-10">
      
      <!-- Brand Header -->
      <div>
        <div class="flex items-center gap-3 mb-12">
           <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-orange-500 to-amber-600 flex items-center justify-center text-white shadow-lg shadow-orange-900/20">
              <span class="material-symbols-outlined text-xl">payments</span>
           </div>
           <div>
             <h3 class="text-white font-bold text-lg leading-none">Checkout</h3>
             <p class="text-[10px] text-stone-500 font-medium uppercase tracking-widest mt-1">Secure Gateway</p>
           </div>
        </div>

        <!-- Vertical Stepper -->
        <div class="relative space-y-0">
          <!-- Connecting Line -->
          <div class="absolute left-[19px] top-5 bottom-5 w-[2px] bg-stone-800 -z-10">
             <div class="w-full bg-gradient-to-b from-orange-500 to-amber-500 transition-all duration-700"
                  :style="'height: ' + ((currentPaymentStep - 1) * 50) + '%'"></div>
          </div>

          <template x-for="(step, index) in ['Identity', 'Payment', 'Confirmation']" :key="index">
            <div class="flex items-center gap-4 py-4 group">
              <!-- Circle -->
              <div class="w-10 h-10 rounded-full flex items-center justify-center text-sm font-bold border-2 transition-all duration-500 z-10"
                   :class="{
                       'bg-stone-900 border-orange-500 text-orange-500 shadow-[0_0_15px_rgba(249,115,22,0.3)]': currentPaymentStep === index + 1,
                       'bg-emerald-500 border-emerald-500 text-black': currentPaymentStep > index + 1,
                       'bg-stone-900 border-stone-800 text-stone-600': currentPaymentStep < index + 1
                   }">
                   <template x-if="currentPaymentStep > index + 1">
                       <span class="material-symbols-outlined text-base font-bold">check</span>
                   </template>
                   <template x-if="currentPaymentStep <= index + 1">
                       <span x-text="index + 1"></span>
                   </template>
              </div>
              
              <!-- Text -->
              <div class="flex flex-col">
                  <span class="text-xs font-bold uppercase tracking-wider transition-colors duration-300"
                        :class="currentPaymentStep >= index + 1 ? 'text-white' : 'text-stone-600'" 
                        x-text="step"></span>
                  <span class="text-[10px] text-stone-500" x-text="index === 0 ? 'Your Details' : (index === 1 ? 'GCash Transfer' : 'Get Receipt')"></span>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- Live Order Summary Card -->
      <div class="relative overflow-hidden rounded-2xl bg-stone-900/50 border border-white/5 p-6 backdrop-blur-md group">
         <div class="absolute -top-10 -right-10 w-32 h-32 bg-orange-500/10 rounded-full blur-2xl group-hover:bg-orange-500/20 transition-colors"></div>
         
         <p class="text-[10px] text-stone-400 uppercase tracking-widest font-bold mb-1">Total Due</p>
         <div class="flex items-baseline gap-1 mb-2">
             <span class="text-lg font-medium text-orange-500">₱</span>
             <span class="text-4xl font-bold text-white tracking-tight" x-text="paymentForm.amount"></span>
         </div>
         <div class="flex items-center justify-between border-t border-white/5 pt-3">
             <span class="text-xs text-stone-300 font-medium truncate max-w-[150px]" x-text="paymentForm.planName"></span>
             <div x-show="paymentForm.applyStudentDiscount" x-transition class="flex items-center gap-1 text-[10px] font-bold text-emerald-400 bg-emerald-500/10 px-2 py-0.5 rounded border border-emerald-500/20">
                 <span class="material-symbols-outlined text-[12px]">sell</span> -15%
             </div>
         </div>
      </div>
    </aside>

    <!-- Right Panel: Main Form Area -->
    <main class="flex-1 relative flex flex-col h-full overflow-hidden">
      
      <!-- Mobile Close Button -->
      <button @click="showPaymentModal = false; currentPaymentStep = 1" class="absolute top-6 right-6 z-50 p-2 rounded-full bg-stone-800/50 text-stone-400 hover:text-white hover:bg-stone-700 transition-colors border border-white/5">
        <span class="material-symbols-outlined text-xl">close</span>
      </button>

      <!-- Scrollable Content -->
      <div class="flex-1 overflow-y-auto custom-scrollbar">
        <div class="p-6 md:p-12 lg:p-16 min-h-full flex flex-col justify-center max-w-3xl mx-auto">
            
            <!-- STEP 1: IDENTITY -->
            <div x-show="currentPaymentStep === 1" 
                 x-transition:enter="transition ease-out duration-500" 
                 x-transition:enter-start="opacity-0 translate-x-10" 
                 x-transition:enter-end="opacity-100 translate-x-0">
                
                <header class="mb-10">
                    <h2 class="text-4xl font-bold text-white mb-3">Who's joining us?</h2>
                    <p class="text-stone-400">Fill in your details to create your member profile.</p>
                </header>

                <form @submit.prevent class="space-y-6">
                    <div class="grid grid-cols-2 gap-5">
                        <div class="space-y-1.5">
                            <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">First Name</label>
                            <input x-model="paymentForm.firstName" @blur="validateField('firstName')" type="text" 
                                class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-4 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none font-medium placeholder-stone-700" placeholder="Juan">
                            <p x-show="errors.firstName" x-text="errors.firstName" class="text-[10px] text-red-400 ml-1"></p>
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">Last Name</label>
                            <input x-model="paymentForm.lastName" @blur="validateField('lastName')" type="text" 
                                class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-4 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none font-medium placeholder-stone-700" placeholder="Dela Cruz">
                            <p x-show="errors.lastName" x-text="errors.lastName" class="text-[10px] text-red-400 ml-1"></p>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">Email Address</label>
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-stone-500">mail</span>
                            <input x-model="paymentForm.email" @input.debounce="validateField('email')" type="email" 
                                class="w-full bg-stone-900 border border-white/10 rounded-xl pl-12 pr-4 py-4 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none font-medium placeholder-stone-700" placeholder="juan@example.com">
                        </div>
                        <p x-show="errors.email" x-text="errors.email" class="text-[10px] text-red-400 ml-1"></p>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">Mobile Number</label>
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-stone-500">smartphone</span>
                            <input x-model="paymentForm.phone" @blur="validateField('phone')" type="tel" 
                                class="w-full bg-stone-900 border border-white/10 rounded-xl pl-12 pr-4 py-4 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none font-medium placeholder-stone-700" placeholder="Enter your number">
                        </div>
                        <p x-show="errors.phone" x-text="errors.phone" class="text-[10px] text-red-400 ml-1"></p>
                    </div>

                    <!-- Modern Student Discount Toggle with Smart Upload -->
                    <div class="pt-4">
                         <div class="relative rounded-2xl border transition-all duration-300 overflow-hidden"
                              :class="paymentForm.applyStudentDiscount ? 'bg-stone-900 border-orange-500/50 shadow-[0_0_20px_rgba(249,115,22,0.1)]' : 'bg-stone-900/50 border-white/10 hover:border-white/20'">
                            
                            <div @click="paymentForm.applyStudentDiscount = !paymentForm.applyStudentDiscount" class="p-5 flex items-center justify-between cursor-pointer relative z-10">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 rounded-lg bg-stone-800 flex items-center justify-center border border-white/5 transition-colors"
                                         :class="paymentForm.applyStudentDiscount ? 'text-orange-500 border-orange-500/20' : 'text-stone-400'">
                                        <span class="material-symbols-outlined">school</span>
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-white">Student Discount</h4>
                                        <p class="text-xs text-stone-400">Upload ID to save 15%</p>
                                    </div>
                                </div>
                                <div class="w-12 h-6 rounded-full p-1 transition-colors duration-300" 
                                     :class="paymentForm.applyStudentDiscount ? 'bg-orange-600' : 'bg-stone-700'">
                                    <div class="bg-white w-4 h-4 rounded-full shadow-md transform transition-transform duration-300"
                                         :class="paymentForm.applyStudentDiscount ? 'translate-x-6' : 'translate-x-0'"></div>
                                </div>
                            </div>

                            <!-- Smart Expandable Upload Area -->
                            <div x-show="paymentForm.applyStudentDiscount" x-collapse>
                                <div class="p-5 pt-0 border-t border-white/5 bg-black/20">
                                    <div class="mt-4">
                                        <!-- Smart Dropzone -->
                                        <label class="group relative flex flex-col items-center justify-center w-full h-40 rounded-xl border-2 border-dashed transition-all cursor-pointer overflow-hidden"
                                               :class="isValidatingStudentId ? 'border-orange-500/50 bg-orange-500/5' : (isStudentIdValidated ? 'border-emerald-500/50 bg-emerald-500/5' : 'border-stone-700 hover:border-orange-500 hover:bg-stone-800')">
                                            
                                            <input type="file" @change="validateStudentIdWithOCR($event)" accept="image/*" class="hidden" :disabled="isValidatingStudentId" />
                                            
                                            <!-- Scan Animation Overlay -->
                                            <div x-show="isValidatingStudentId" class="absolute inset-0 bg-stone-900/80 z-20 flex flex-col items-center justify-center">
                                                <!-- Laser Scan Line -->
                                                <div class="absolute top-0 left-0 w-full h-1 bg-orange-500 shadow-[0_0_15px_#f97316] animate-[scan_2s_infinite_linear]"></div>
                                                <div class="w-12 h-12 rounded-full border-2 border-orange-500 border-t-transparent animate-spin mb-3"></div>
                                                <span class="text-xs font-bold text-orange-400 animate-pulse">Verifying ID...</span>
                                            </div>

                                            <!-- Success State -->
                                            <template x-if="isStudentIdValidated && !isValidatingStudentId">
                                                <div class="text-center z-10">
                                                    <div class="inline-flex p-3 bg-emerald-500/20 rounded-full text-emerald-400 mb-2 shadow-lg shadow-emerald-500/10">
                                                        <span class="material-symbols-outlined text-2xl">verified_user</span>
                                                    </div>
                                                    <p class="text-sm text-white font-bold">Verification Successful</p>
                                                    <p class="text-xs text-emerald-400/80 mt-1" x-text="studentValidatedSchool"></p>
                                                </div>
                                            </template>
                                            
                                            <!-- Idle State -->
                                            <template x-if="!isStudentIdValidated && !isValidatingStudentId">
                                                <div class="text-center z-10 p-4">
                                                    <div class="w-12 h-12 rounded-full bg-stone-800 flex items-center justify-center mx-auto mb-3 group-hover:scale-110 transition-transform group-hover:bg-orange-500/20 group-hover:text-orange-500 text-stone-500">
                                                        <span class="material-symbols-outlined text-2xl">id_card</span>
                                                    </div>
                                                    <p class="text-sm font-bold text-white mb-1">Click to Upload School ID</p>
                                                    <p class="text-[10px] text-stone-500">Supports JPG, PNG (Max 5MB)</p>
                                                </div>
                                            </template>

                                            <!-- Background Preview -->
                                            <template x-if="paymentForm.studentIdPreview && !isValidatingStudentId">
                                                <img :src="paymentForm.studentIdPreview" class="absolute inset-0 w-full h-full object-cover opacity-20 pointer-events-none" />
                                            </template>
                                        </label>
                                    </div>
                                    <p x-show="errors.studentProof" x-text="errors.studentProof" class="mt-3 text-[10px] text-red-400 text-center bg-red-500/10 py-1 rounded"></p>
                                    
                                    <!-- Manual Verification Fallback -->
                                    <div x-show="!isStudentIdValidated && !isValidatingStudentId && paymentForm.studentIdFile" class="mt-4 text-center">
                                        <p class="text-xs text-stone-400 mb-2">Automated check failed? You can request a manual review.</p>
                                        <button @click.prevent="requestManualVerification()" 
                                                :disabled="isRequestingManualVerification || manualVerificationRequested"
                                                class="text-xs font-bold px-4 py-2 rounded-lg transition-colors w-full"
                                                :class="{
                                                    'bg-blue-600/20 text-blue-300 hover:bg-blue-600/40': !manualVerificationRequested,
                                                    'bg-stone-700 text-stone-400 cursor-not-allowed': manualVerificationRequested
                                                }">
                                            <span x-show="!isRequestingManualVerification" x-text="manualVerificationRequested ? 'Request Sent for Review' : 'Request Manual Verification'"></span>
                                            <span x-show="isRequestingManualVerification" class="animate-pulse">Submitting...</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                         </div>
                    </div>

                    <div class="flex justify-end pt-8">
                        <button @click="nextStep()" type="button" 
                            :disabled="paymentForm.applyStudentDiscount && (!isStudentIdValidated || isValidatingStudentId)"
                            class="px-8 py-3.5 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 hover:scale-[1.02] active:scale-[0.98] transition-all disabled:opacity-50 disabled:shadow-none">
                            <span x-text="paymentForm.applyStudentDiscount && !isStudentIdValidated ? 'Verify ID to Continue' : 'Continue to Payment'"></span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- STEP 2: PAYMENT -->
            <div x-show="currentPaymentStep === 2" 
                 x-transition:enter="transition ease-out duration-500" 
                 x-transition:enter-start="opacity-0 translate-x-10" 
                 x-transition:enter-end="opacity-100 translate-x-0">
                
                <header class="mb-8">
                    <h2 class="text-4xl font-bold text-white mb-3">Secure Payment</h2>
                    <p class="text-stone-400">Use GCash and upload your receipt.</p>
                </header>

                <div class="flex flex-col lg:flex-row gap-8">
                    <!-- QR Terminal -->
                    <div class="w-full lg:w-5/12">
                        <div class="bg-gradient-to-b from-[#0055ff] to-[#003db3] rounded-[2rem] p-6 text-center relative overflow-hidden shadow-2xl shadow-blue-900/30 border border-white/10 group">
                            <div class="absolute -top-20 -right-20 w-48 h-48 bg-white/10 rounded-full blur-3xl"></div>
                            
                            <img x-show="paymentForm.pm === 'GCash'" src="img/Gcash.png" alt="GCash" class="h-6 mx-auto mb-6 opacity-90 brightness-200 relative z-10" />
                            
                            <div class="bg-white p-2.5 rounded-2xl mx-auto w-fit shadow-lg mb-6 transform group-hover:scale-105 transition-transform duration-500 relative z-10">
                                <img src="img/gcash-qr.jpg" alt="QR" class="w-40 h-40 rounded-lg object-cover" />
                            </div>
                            
                            <div class="bg-blue-900/40 rounded-xl p-3 backdrop-blur-sm border border-white/10">
                                <p class="text-blue-100 text-[10px] font-bold uppercase tracking-wider mb-1">Merchant Number</p>
                                <p class="text-white font-mono text-sm tracking-widest">0917-123-4567</p>
                            </div>
                        </div>
                    </div>

                    <!-- Payment Inputs -->
                    <div class="w-full lg:w-7/12 space-y-5">
                        <!-- Upload Proof First -->
                        <div>
                             <label class="block text-[11px] font-bold text-stone-500 uppercase tracking-wider mb-2 ml-1">1. Upload Proof of Payment</label>
                             <label class="group relative flex flex-col items-center justify-center w-full h-32 rounded-xl border-2 border-dashed bg-stone-900/50 hover:bg-stone-900/80 transition-all cursor-pointer overflow-hidden"
                                    :class="isProofDragOver ? 'border-blue-500 ring-2 ring-blue-500/30' : 'border-stone-700 hover:border-blue-500'"
                                    @dragover.prevent="handleProofDragOver()"
                                    @dragenter.prevent="handleProofDragOver()"
                                    @dragleave.prevent="handleProofDragLeave()"
                                    @drop.prevent="handleProofDrop($event)">
                                 <input type="file" @change="handleProofOfPaymentChange($event)" accept="image/*" class="hidden" />
                                 
                                 <!-- Scan Animation for Receipt -->
                                 <div x-show="isValidatingProof" class="absolute inset-0 bg-stone-900/90 z-20 flex flex-col items-center justify-center">
                                     <div class="absolute w-full h-[2px] bg-blue-500 shadow-[0_0_10px_#3b82f6] animate-[scan_1.5s_infinite_linear]"></div>
                                     <div class="text-blue-400 text-xs font-mono animate-pulse mt-8">EXTRACTING REF NO...</div>
                                 </div>

                                 <!-- Preview Background -->
                                 <template x-if="paymentForm.proofOfPaymentPreview">
                                     <img :src="paymentForm.proofOfPaymentPreview" class="absolute inset-0 w-full h-full object-cover opacity-40 group-hover:opacity-20 transition-opacity" />
                                 </template>

                                 <div class="z-10 flex flex-col items-center">
                                     <div class="w-10 h-10 rounded-full bg-stone-800 flex items-center justify-center group-hover:bg-blue-600 group-hover:text-white text-stone-400 transition-colors mb-2 shadow-lg">
                                         <span class="material-symbols-outlined text-lg" x-text="paymentForm.proofOfPaymentFile ? 'check' : 'upload_file'"></span>
                                     </div>
                                     <p class="text-xs font-bold text-white group-hover:text-blue-400 transition-colors" x-text="paymentForm.proofOfPaymentFile ? 'Receipt Uploaded' : 'Drag & Drop or Click to Upload Receipt'"></p>
                                 </div>
                             </label>
                        </div>

                        <div class="space-y-1.5">
                            <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">2. Reference Number</label>
                            <div class="relative group">
                                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-stone-500 group-focus-within:text-blue-500 transition-colors">tag</span>
                                <input x-model="paymentForm.gcashReference" 
                                       @input="formatGcashReference()"
                                       type="text" 
                                       maxlength="13"
                                       class="w-full bg-stone-900 border border-white/10 rounded-xl pl-12 pr-4 py-4 text-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500 transition-all outline-none font-mono tracking-widest placeholder-stone-700" 
                                       placeholder="0000 000 0000"
                                       :class="{'border-green-500/50 focus:border-green-500 focus:ring-green-500': isProofValidated}">
                                
                                <!-- AI Auto-fill Badge -->
                                <div x-show="isProofValidated" x-transition class="absolute right-4 top-1/2 -translate-y-1/2 flex items-center gap-1 text-[10px] font-bold text-green-400 bg-green-500/10 px-2 py-1 rounded border border-green-500/20">
                                    <span class="material-symbols-outlined text-[12px]">auto_awesome</span>
                                    <span>Auto-filled</span>
                                </div>
                            </div>
                            <p x-show="errors.gcashReference" x-text="errors.gcashReference" class="text-[10px] text-red-400 ml-1"></p>
                        </div>
                        <p x-show="errors.proofOfPayment" x-text="errors.proofOfPayment" class="text-[10px] text-red-400 ml-1"></p>

                         <div class="space-y-1.5">
                            <label class="text-[11px] font-bold text-stone-500 uppercase tracking-wider ml-1">3. Sender Name</label>
                            <div class="relative group">
                                <input x-model="paymentForm.gcashName" type="text" 
                                    class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-4 text-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500 transition-all outline-none font-medium placeholder-stone-700" 
                                    placeholder="Enter sender name">
                            </div>
                            <p x-show="errors.gcashName" x-text="errors.gcashName" class="text-[10px] text-red-400 ml-1"></p>
                        </div>

                        <div class="flex gap-4 pt-6">
                            <button @click="prevStep()" class="px-6 py-3.5 rounded-xl font-bold text-stone-500 hover:text-white hover:bg-white/5 transition-all">Back</button>
                            <button @click="nextStep()" 
                                :disabled="!paymentForm.gcashReference || !paymentForm.proofOfPaymentFile || isValidatingProof"
                                class="flex-1 bg-blue-600 hover:bg-blue-500 text-white rounded-xl font-bold py-3.5 transition-all shadow-lg shadow-blue-900/30 disabled:opacity-50 disabled:shadow-none flex items-center justify-center gap-2">
                                <span x-show="!isValidatingProof">Verify & Pay</span>
                                <span x-show="isValidatingProof" class="animate-pulse">Processing...</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 3: CONFIRMATION (Digital Receipt) -->
            <div x-show="currentPaymentStep === 3" 
                 x-transition:enter="transition ease-out duration-700" 
                 x-transition:enter-start="opacity-0 scale-90" 
                 x-transition:enter-end="opacity-100 scale-100"
                 class="flex flex-col items-center justify-center h-full"
                 x-effect="
                    if (currentPaymentStep === 3 && typeof confetti === 'function') {
                        const canvas = document.getElementById('confetti-canvas');
                        const myConfetti = confetti.create(canvas, {
                            resize: true,
                            useWorker: true
                        });
                        myConfetti({
                            particleCount: 150,
                            spread: 180,
                            origin: { y: 0.6 },
                            zIndex: 200
                        });
                    }
                 "
                 >
                
                <div class="relative mb-8">
                    <h2 class="text-3xl font-bold text-white animate-floaty">Payment Authorized</h2>
                </div>
                <!-- Ticket Card -->
                <div class="w-full max-w-sm bg-stone-200 text-stone-900 rounded-3xl overflow-hidden shadow-[0_0_50px_rgba(255,255,255,0.1)] relative">
                    <!-- Top Section -->
                    <div class="p-8 pb-10 border-b-2 border-dashed border-stone-400 relative bg-white">
                        <!-- Hole Punch -->
                        <div class="absolute -bottom-3 -left-3 w-6 h-6 bg-[#0c0a09] rounded-full"></div>
                        <div class="absolute -bottom-3 -right-3 w-6 h-6 bg-[#0c0a09] rounded-full"></div>

                        <div class="flex justify-between items-start mb-6">
                            <div class="w-10 h-10 bg-black text-white rounded-full flex items-center justify-center">
                                <span class="material-symbols-outlined text-xl">check</span>
                            </div>
                            <span class="bg-green-100 text-green-700 text-[10px] font-bold px-2 py-1 rounded uppercase tracking-wider">Paid</span>
                        </div>
                        
                        <p class="text-[10px] text-stone-400 uppercase tracking-widest font-bold mb-1">Total Amount</p>
                        <div class="text-4xl font-black tracking-tighter">₱<span x-text="paymentForm.amount"></span></div>
                    </div>

                    <!-- Bottom Section -->
                    <div class="p-8 pt-10 bg-stone-100 space-y-3">
                        <div class="flex justify-between text-xs">
                            <span class="text-stone-500 font-medium">Customer</span>
                            <span class="font-bold text-stone-900" x-text="paymentForm.firstName + ' ' + paymentForm.lastName"></span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-stone-500 font-medium">Ref Number</span>
                            <span class="font-mono font-bold text-stone-900" x-text="paymentForm.gcashReference"></span>
                        </div>
                        <div class="flex justify-between text-xs">
                            <span class="text-stone-500 font-medium">Date</span>
                            <span class="font-bold text-stone-900" x-text="new Date().toLocaleDateString()"></span>
                        </div>
                    </div>

                    <!-- Barcode Strip -->
                    <div class="h-12 bg-stone-200 flex items-center justify-center opacity-50 overflow-hidden">
                        <div class="w-full h-full bg-[url('data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0IiBoZWlnaHQ9IjQwIj48cmVjdCB3aWR0aD0iMiIgaGVpZ2h0PSI0MCIgZmlsbD0iIzAwMCIvPjwvc3ZnPg==')]"></div>
                    </div>
                </div>

                <div class="mt-10 flex gap-4">
                     <button @click="prevStep()" class="text-stone-500 hover:text-white text-sm font-bold px-4 py-2">Make Changes</button>
                     <button @click="initiateGcashPayment(paymentForm)" :disabled="isSubmittingPayment" class="px-8 py-3 bg-white hover:bg-stone-200 text-black font-bold rounded-full shadow-lg hover:scale-105 transition-all w-48 text-center">
                         <span x-text="isSubmittingPayment ? 'Processing...' : 'Finish'"></span>
                     </button>
                </div>
            </div>

        </div>
      </div>
    </main>
  </div>
</div>