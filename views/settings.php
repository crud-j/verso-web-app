<!-- Settings Section -->
<section x-show="currentView==='settings'" 
         x-transition:enter="transition ease-out duration-500"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         class="flex-1 h-full overflow-hidden bg-stone-950 font-sans" x-cloak>
    
    <div class="flex flex-col lg:flex-row h-full max-w-[1600px] mx-auto">
        
        <!-- Sidebar Navigation -->
        <aside class="w-full lg:w-72 flex-shrink-0 p-6 lg:py-10 lg:pl-10 flex flex-col gap-8 z-10">
            <div>
                <h2 class="text-3xl font-bold text-white tracking-tight flex items-center gap-3">
                    <span class="w-8 h-8 rounded-lg bg-orange-600 flex items-center justify-center shadow-lg shadow-orange-900/20">
                        <span class="material-symbols-outlined text-lg text-white">settings</span>
                    </span>
                    Settings
                </h2>
                <p class="text-stone-400 text-sm mt-2 ml-1">Manage your account preferences</p>
            </div>

            <!-- Nav Tabs -->
            <nav class="flex flex-row lg:flex-col gap-2 overflow-x-auto lg:overflow-visible scrollbar-hide pb-2 lg:pb-0">
                <template x-for="item in [
                    {id: 1, label: 'General', icon: 'tune'},
                    {id: 2, label: 'My Profile', icon: 'person'},
                    {id: 3, label: 'Recovery', icon: 'lock_reset'},
                    {id: 5, label: 'Student Discount', icon: 'school'}
                ]">
                    <button @click="settingsTab = item.id"
                        class="flex items-center gap-3 px-4 py-3.5 rounded-xl text-sm font-bold transition-all duration-300 whitespace-nowrap group relative overflow-hidden"
                        :class="settingsTab === item.id ? 'bg-white text-stone-950 shadow-xl' : 'text-stone-400 hover:text-white hover:bg-white/5'">
                        
                        <span class="material-symbols-outlined text-[20px]" 
                              :class="settingsTab === item.id ? 'text-orange-600' : 'text-stone-500 group-hover:text-stone-300'" 
                              x-text="item.icon"></span>
                        <span x-text="item.label"></span>
                        
                        <!-- Active Indicator -->
                        <div x-show="settingsTab === item.id" class="absolute left-0 top-1/2 -translate-y-1/2 w-1 h-6 bg-orange-600 rounded-r-full"></div>
                    </button>
                </template>
            </nav>

            <!-- Logout Button (Optional Placement) -->
            <div class="mt-auto hidden lg:block">
                 <button class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-bold text-red-400 hover:text-red-300 hover:bg-red-500/10 transition-colors w-full text-left">
                    <span class="material-symbols-outlined">logout</span>
                    Sign Out
                 </button>
            </div>
        </aside>

        <!-- Main Content Area -->
        <main class="flex-1 lg:p-6 h-full overflow-hidden">
            <div class="h-full bg-[#0c0a09] lg:border border-white/10 lg:rounded-[2.5rem] relative overflow-hidden flex flex-col shadow-2xl">
                <!-- Inner Glow -->
                <div class="absolute top-0 left-0 right-0 h-px bg-gradient-to-r from-transparent via-white/10 to-transparent"></div>
                <div class="absolute top-0 left-0 w-full h-full bg-[radial-gradient(ellipse_at_top_right,_var(--tw-gradient-stops))] from-stone-800/20 via-stone-950/0 to-transparent pointer-events-none"></div>

                <div class="flex-1 overflow-y-auto scrollbar-hide p-6 md:p-10 relative z-10">
                    
                    <!-- Tab 1: General Dashboard -->
                    <div x-show="settingsTab === 1" x-transition:enter="transition ease-out duration-300" class="space-y-8 max-w-4xl">
                        
                        <!-- Quick Actions Grid -->
                        <div>
                            <h3 class="text-xl font-bold text-white mb-6">Account & Security</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Profile Card -->
                                <button @click="settingsTab = 2" class="group relative overflow-hidden rounded-2xl bg-stone-900/40 border border-white/5 p-6 text-left hover:border-white/10 transition-all hover:-translate-y-1">
                                    <div class="absolute inset-0 bg-gradient-to-br from-orange-500/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
                                    <div class="w-12 h-12 rounded-full bg-stone-800 flex items-center justify-center mb-4 text-orange-500 group-hover:scale-110 transition-transform">
                                        <span class="material-symbols-outlined">person_edit</span>
                                    </div>
                                    <h4 class="text-lg font-bold text-white mb-1">Edit Profile</h4>
                                    <p class="text-stone-500 text-sm">Update personal details and bio</p>
                                </button>

                                <!-- Recovery Card -->
                                <button @click="settingsTab = 3" class="group relative overflow-hidden rounded-2xl bg-stone-900/40 border border-white/5 p-6 text-left hover:border-white/10 transition-all hover:-translate-y-1">
                                    <div class="absolute inset-0 bg-gradient-to-br from-blue-500/5 to-transparent opacity-0 group-hover:opacity-100 transition-opacity"></div>
                                    <div class="w-12 h-12 rounded-full bg-stone-800 flex items-center justify-center mb-4 text-blue-500 group-hover:scale-110 transition-transform">
                                        <span class="material-symbols-outlined">lock_reset</span>
                                    </div>
                                    <h4 class="text-lg font-bold text-white mb-1">Account Recovery</h4>
                                    <p class="text-stone-500 text-sm">Reset password or recover email</p>
                                </button>
                            </div>
                        </div>

                        <!-- Preferences -->
                        <div>
                            <h3 class="text-xl font-bold text-white mb-6">Preferences</h3>
                            <div class="bg-stone-900/40 border border-white/5 rounded-2xl divide-y divide-white/5">
                                <div class="p-6 flex items-center justify-between">
                                    <div class="flex items-center gap-4">
                                        <div class="w-10 h-10 rounded-full bg-stone-800 flex items-center justify-center">
                                            <span class="material-symbols-outlined text-white text-xl">dark_mode</span>
                                        </div>
                                        <div>
                                            <h4 class="font-bold text-white">Dark Mode</h4>
                                            <p class="text-stone-500 text-sm">Adjust the interface appearance</p>
                                        </div>
                                    </div>
                                    <!-- Modern Switch -->
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" @change="toggleTheme()" :checked="isDark" class="sr-only peer">
                                        <div class="w-14 h-7 bg-stone-700 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-orange-600"></div>
                                    </label>
                                </div>
                                <div class="p-6 flex items-center justify-between opacity-50 cursor-not-allowed">
                                    <div class="flex items-center gap-4">
                                        <div class="w-10 h-10 rounded-full bg-stone-800 flex items-center justify-center">
                                            <span class="material-symbols-outlined text-white text-xl">notifications</span>
                                        </div>
                                        <div>
                                            <h4 class="font-bold text-white">Notifications</h4>
                                            <p class="text-stone-500 text-sm">Manage push alerts (Coming Soon)</p>
                                        </div>
                                    </div>
                                    <div class="w-14 h-7 bg-stone-800 rounded-full"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Profile Settings -->
                    <div x-show="settingsTab === 2" x-transition:enter="transition ease-out duration-300" class="max-w-4xl mx-auto">
                        <div class="relative mb-12">
                            <!-- Banner -->
                            <div class="h-48 rounded-3xl bg-gradient-to-r from-orange-900 via-stone-800 to-stone-900 relative overflow-hidden">
                                <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/carbon-fibre.png')] opacity-20"></div>
                                <button @click="settingsTab = 1" class="absolute top-6 left-6 p-2 bg-black/20 backdrop-blur-md rounded-full text-white hover:bg-black/40 transition-colors">
                                    <span class="material-symbols-outlined">arrow_back</span>
                                </button>
                            </div>
                            
                            <!-- Avatar & Info -->
                            <div class="absolute -bottom-10 left-8 md:left-12 flex items-end gap-6">
                                <div class="relative group">
                                    <div class="absolute -inset-1 bg-gradient-to-br from-orange-500 to-amber-500 rounded-full opacity-75 blur group-hover:opacity-100 transition-opacity"></div>
                                    <img :src="profile.avatar" class="relative w-32 h-32 rounded-full border-4 border-[#0c0a09] object-cover bg-stone-800 shadow-2xl">
                                    <label class="absolute bottom-1 right-1 p-2 bg-stone-800 text-white rounded-full border border-stone-700 cursor-pointer hover:bg-orange-600 transition-colors shadow-lg">
                                        <span class="material-symbols-outlined text-sm">photo_camera</span>
                                        <input type="file" class="hidden" accept="image/*" @change="updateProfilePicture">
                                    </label>
                                </div>
                                <div class="mb-2">
                                    <h2 class="text-3xl font-bold text-white" x-text="profile.fullName"></h2>
                                    <span class="text-orange-500 font-semibold text-sm">Member</span>
                                </div>
                            </div>
                        </div>

                        <form @submit.prevent="saveProfileChanges" class="space-y-8 mt-16 px-2">
                             <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="space-y-2">
                                    <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">First Name</label>
                                    <input type="text" x-model="profile.firstName" class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">Last Name</label>
                                    <input type="text" x-model="profile.lastName" class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none">
                                </div>
                            </div>

                            <div class="space-y-2">
                                <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">Email Address</label>
                                <div class="relative">
                                    <span class="absolute left-4 top-1/2 -translate-y-1/2 material-symbols-outlined text-stone-500">mail</span>
                                    <input type="email" x-model="profile.email" class="w-full bg-stone-900 border border-white/10 rounded-xl pl-12 pr-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none">
                                </div>
                            </div>

                             <div class="space-y-2">
                                <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">Bio</label>
                                <textarea x-model="profile.bio" rows="4" class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 focus:border-orange-500 transition-all outline-none resize-none" placeholder="Write something about your fitness goals..."></textarea>
                            </div>

                            <div class="flex justify-end gap-4 pt-4 border-t border-white/5">
                                <button type="button" @click="settingsTab = 1" class="px-6 py-3 rounded-xl font-bold text-stone-400 hover:text-white hover:bg-white/5 transition-all">Cancel</button>
                                <button type="submit" class="px-8 py-3 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 transition-all transform hover:scale-105">
                                    Save Changes
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Tab 3 & 4 (Merged UI logic, controlled by inner state if needed, but keeping tabs for logic compatibility) -->
                    <!-- Recovery Tab (Handling both Email and Password flows visually) -->
                    <div x-show="settingsTab === 3 || settingsTab === 4" x-transition:enter="transition ease-out duration-300" class="max-w-xl mx-auto py-10">
                        <div class="text-center mb-8">
                            <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-stone-800 to-stone-900 border border-white/10 flex items-center justify-center mx-auto mb-6 shadow-xl">
                                <span class="material-symbols-outlined text-4xl text-stone-200" x-text="settingsTab === 3 ? 'mark_email_unread' : 'lock_reset'"></span>
                            </div>
                            <h2 class="text-3xl font-bold text-white mb-2" x-text="settingsTab === 3 ? 'Forgot Email?' : 'Reset Password'"></h2>
                            <p class="text-stone-400">Enter your details below to start the recovery process.</p>
                        </div>

                        <!-- Forgot Email Form -->
                        <form x-show="settingsTab === 3" @submit.prevent="submitForgotEmail" class="space-y-6">
                            <div class="space-y-2">
                                <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">Phone or Username</label>
                                <input type="text" x-model="forgotEmailQuery" class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 outline-none transition-all" placeholder="e.g. @john_doe">
                            </div>
                            <button type="submit" :disabled="!forgotEmailQuery.trim()" class="w-full py-4 rounded-xl font-bold text-white bg-stone-800 hover:bg-stone-700 disabled:opacity-50 transition-all flex items-center justify-center gap-2 border border-white/5">
                                Find Account <span class="material-symbols-outlined text-sm">search</span>
                            </button>
                        </form>

                         <!-- Forgot Password Form -->
                        <form x-show="settingsTab === 4" @submit.prevent="submitForgotPassword" class="space-y-6">
                            <div class="space-y-2">
                                <label class="text-xs font-bold text-stone-500 uppercase tracking-widest ml-1">Email Address</label>
                                <input type="email" x-model="forgotPasswordQuery" class="w-full bg-stone-900 border border-white/10 rounded-xl px-4 py-3.5 text-white focus:ring-1 focus:ring-orange-500 outline-none transition-all" placeholder="name@example.com">
                            </div>
                            <button type="submit" :disabled="!forgotPasswordQuery.trim()" class="w-full py-4 rounded-xl font-bold text-white bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 transition-all shadow-lg shadow-orange-900/20">
                                Send Reset Link
                            </button>
                        </form>

                        <button @click="settingsTab = 1" class="w-full mt-6 text-sm font-semibold text-stone-500 hover:text-white transition-colors">
                            Back to Settings
                        </button>
                    </div>

                    <!-- Tab 5: Student Discount -->
                    <div x-show="settingsTab === 5" x-transition:enter="transition ease-out duration-300" class="max-w-3xl mx-auto">
                        <div class="flex items-center gap-4 mb-8">
                            <button @click="settingsTab = 1" class="lg:hidden p-2 bg-white/5 rounded-full text-white"><span class="material-symbols-outlined">arrow_back</span></button>
                            <h3 class="text-2xl font-bold text-white">Student Discount</h3>
                        </div>

                        <!-- Status Card -->
                        <div class="relative overflow-hidden rounded-2xl border p-6 mb-8 flex flex-col md:flex-row items-center gap-6"
                             :class="{
                                'bg-emerald-900/20 border-emerald-500/30': profile.student_status === 'approved',
                                'bg-amber-900/20 border-amber-500/30': profile.student_status === 'pending',
                                'bg-red-900/20 border-red-500/30': profile.student_status === 'rejected',
                                'bg-stone-900/40 border-white/10': !profile.student_status || profile.student_status === 'none'
                             }">
                            
                            <!-- Icon -->
                            <div class="w-16 h-16 rounded-full flex items-center justify-center shrink-0"
                                 :class="{
                                    'bg-emerald-500/20 text-emerald-400': profile.student_status === 'approved',
                                    'bg-amber-500/20 text-amber-400': profile.student_status === 'pending',
                                    'bg-red-500/20 text-red-400': profile.student_status === 'rejected',
                                    'bg-stone-800 text-stone-400': !profile.student_status || profile.student_status === 'none'
                                 }">
                                 <span class="material-symbols-outlined text-3xl" x-text="profile.student_status === 'approved' ? 'verified' : (profile.student_status === 'rejected' ? 'error' : 'school')"></span>
                            </div>

                            <div class="flex-1 text-center md:text-left">
                                <h4 class="text-lg font-bold text-white mb-1">
                                    Current Status: 
                                    <span class="capitalize" :class="{
                                        'text-emerald-400': profile.student_status === 'approved',
                                        'text-amber-400': profile.student_status === 'pending',
                                        'text-red-400': profile.student_status === 'rejected',
                                        'text-stone-400': !profile.student_status || profile.student_status === 'none'
                                    }" x-text="profile.student_status || 'Not Applied'"></span>
                                </h4>
                                
                                <p class="text-sm text-stone-400" x-show="!profile.student_status || profile.student_status === 'none'">
                                    Verify your student status to unlock a <span class="text-white font-bold" x-text="(studentDiscountPercent * 100) + '%'"></span> discount on all memberships.
                                </p>
                                <p class="text-sm text-stone-400" x-show="profile.student_status === 'approved'">
                                    Discount active until <span class="text-white font-bold" x-text="new Date(profile.student_discount_expiry).toLocaleDateString()"></span>.
                                </p>
                                <p class="text-sm text-stone-400" x-show="profile.student_status === 'pending'">
                                    Our team is reviewing your documents. This usually takes 24 hours.
                                </p>
                            </div>
                        </div>

                        <!-- Upload Form -->
                        <div class="bg-stone-900/40 border border-white/5 rounded-2xl p-8" x-show="profile.student_status !== 'approved' && profile.student_status !== 'pending'">
                            <h4 class="font-bold text-white mb-4">Submit Verification</h4>
                            <form @submit.prevent="submitStudentProof" class="space-y-6">
                                <div class="group relative border-2 border-dashed border-stone-700 hover:border-orange-500/50 rounded-2xl p-8 transition-colors text-center cursor-pointer bg-stone-900/50">
                                    <input type="file" required accept="image/jpeg,image/png,image/webp" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10"/>
                                    <div class="flex flex-col items-center gap-3">
                                        <div class="w-12 h-12 rounded-full bg-stone-800 flex items-center justify-center group-hover:bg-orange-500/10 transition-colors">
                                            <span class="material-symbols-outlined text-stone-400 group-hover:text-orange-500">cloud_upload</span>
                                        </div>
                                        <div>
                                            <p class="text-stone-300 font-medium">Click to upload ID or Drag & Drop</p>
                                            <p class="text-stone-500 text-xs mt-1">JPG, PNG or WEBP (Max 5MB)</p>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="w-full py-4 rounded-xl font-bold text-white shadow-lg shadow-orange-900/20 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 transition-all">
                                    Submit Application
                                </button>
                            </form>
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>
</section>