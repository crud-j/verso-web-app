<!-- User Profile Modal (Public View) -->
<div x-show="showUserProfileModal" 
     class="fixed inset-0 z-[80] flex justify-center items-center p-4 sm:p-6" 
     x-cloak 
     style="display: none;">

    <!-- Backdrop -->
    <div x-show="showUserProfileModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="absolute inset-0 bg-black/70 backdrop-blur-sm"
         @click="showUserProfileModal = false"></div>

    <!-- Modal Card -->
        <div @click.away="showUserProfileModal = false" 
            class="w-full max-w-lg max-h-[85vh] flex flex-col bg-[#111113] border border-white/10 rounded-3xl shadow-2xl overflow-hidden relative z-10"
         x-show="showUserProfileModal" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-8 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 translate-y-8 scale-95">

        <!-- Decorative Header Background -->
        <div class="h-36 absolute top-0 w-full z-0 pointer-events-none">
            <div class="absolute inset-0 bg-gradient-to-b from-stone-800/70 to-[#111113]"></div>
            <div class="absolute bottom-0 left-0 w-full h-16 bg-gradient-to-t from-[#111113] to-transparent"></div>
        </div>

        <button @click="showUserProfileModal = false" class="absolute top-4 right-4 z-20 p-2 rounded-full bg-black/30 border border-white/10 hover:bg-white/10 text-stone-300 hover:text-white transition-all">
            <span class="material-symbols-outlined text-xl">close</span>
        </button>

        <div class="overflow-y-auto overflow-x-hidden flex-1 p-6 md:p-8 scrollbar-hide z-10 relative">
            
            <div class="flex flex-col items-center text-center mt-4">
                <div class="relative">
                    <img :alt="viewedUser.name" class="relative w-32 h-32 rounded-full border-4 border-[#111113] object-cover shadow-lg" :src="viewedUser.avatar" />
                </div>
                
                <h2 class="text-3xl font-black text-white mt-4 tracking-tight" x-text="viewedUser.name"></h2>
                <div class="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-white/[0.04] border border-white/10 mt-2">
                    <span class="text-orange-400 font-bold text-sm" x-text="'@' + viewedUser.username"></span>
                </div>
                
                <div class="mt-6 p-5 rounded-2xl bg-[#161619] border border-white/10 w-full relative">
                    <span class="material-symbols-outlined absolute top-3 left-3 text-stone-600 text-2xl">format_quote</span>
                    <p class="text-stone-300 text-sm leading-relaxed relative z-10 px-2" x-text="viewedUser.bio || 'No bio available.'"></p>
                </div>
            </div>

            <div class="mt-8" x-show="viewedUser.tags && viewedUser.tags.length > 0">
                <div class="flex items-center justify-center gap-2 mb-4">
                    <div class="h-px bg-gradient-to-r from-transparent via-stone-700 to-transparent flex-1"></div>
                    <span class="text-[10px] font-bold text-stone-500 uppercase tracking-widest">Interests</span>
                    <div class="h-px bg-gradient-to-r from-transparent via-stone-700 to-transparent flex-1"></div>
                </div>
                <div class="flex flex-wrap justify-center gap-2">
                    <template x-for="tag in viewedUser.tags" :key="tag">
                        <span class="bg-[#17171a] border border-white/10 text-stone-300 text-xs font-medium px-3 py-1.5 rounded-lg" x-text="tag"></span>
                    </template>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4 mt-8 pb-8 border-b border-white/5">
                <div class="bg-[#161619] p-4 rounded-2xl border border-white/10 text-center group hover:border-white/20 transition-colors">
                    <span class="block font-black text-white text-3xl" x-text="viewedUser.buddy_count || 0"></span>
                    <span class="text-[10px] font-bold text-stone-500 uppercase tracking-wider">Buddies</span>
                </div>
                <div class="bg-[#161619] p-4 rounded-2xl border border-white/10 text-center group hover:border-white/20 transition-colors">
                    <span class="block font-black text-white text-3xl" x-text="viewedUser.posts ? viewedUser.posts.length : 0"></span>
                    <span class="text-[10px] font-bold text-stone-500 uppercase tracking-wider">Posts</span>
                </div>
            </div>

            <div class="mt-8">
                <h4 class="text-xs font-bold text-stone-500 uppercase tracking-wider mb-5 pl-1">Recent Activity</h4>
                <div class="space-y-4">
                    <template x-if="!viewedUser.posts || viewedUser.posts.length === 0" x-cloak>
                        <div class="text-center py-12 opacity-40 border-2 border-dashed border-stone-800 rounded-2xl">
                            <span class="material-symbols-outlined text-4xl text-stone-600 mb-2">feed</span>
                            <p class="text-sm text-stone-500">No public activity yet.</p>
                        </div>
                    </template>

                    <template x-for="post in (viewedUser.posts || []).filter(p => {
                        const isOwnPost = p.author_id === currentUserId;
                        const isCommunity = p.visibility === 'community';
                        const isVisibleToBuddy = p.visibility === 'buddies' && viewedUser.isBuddy;
                        return isCommunity || isVisibleToBuddy || (isOwnPost && p.visibility !== 'me');
                    })" :key="post.id">
                        <div class="bg-[#161619] p-5 rounded-2xl border border-white/10 hover:bg-[#1b1b1f] hover:border-white/20 transition-all duration-300">
                            <div class="flex gap-4">
                                <img :src="post.author_avatar" class="w-10 h-10 rounded-full object-cover border border-white/5 opacity-80" />
                                <div class="flex-1 min-w-0">
                                    <div class="flex justify-between items-baseline mb-1">
                                        <p class="font-bold text-white text-sm" x-text="post.author_name"></p>
                                        <div class="flex items-center gap-1.5 text-[10px] text-stone-500 font-mono">
                                            <span x-text="new Date(post.created_at).toLocaleDateString()"></span>
                                            <span class="material-symbols-outlined text-[12px]" 
                                                  x-text="post.visibility === 'community' ? 'public' : 'group'"></span>
                                        </div>
                                    </div>
                                    <p class="text-sm text-stone-300 whitespace-pre-wrap leading-relaxed" x-text="post.content"></p>
                                    <template x-if="post.image">
                                        <div class="mt-3 rounded-xl overflow-hidden border border-white/10">
                                            <img :src="post.image" class="w-full h-32 object-cover hover:scale-105 transition-transform duration-500" />
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div class="p-4 bg-[#111113] border-t border-white/10 grid grid-cols-2 gap-3 z-20">
            <button @click="blockUser(viewedUser)" class="flex items-center justify-center gap-2 text-xs font-bold text-red-300 bg-red-950/20 hover:bg-red-900/30 border border-red-900/30 py-3.5 px-4 rounded-xl transition-all active:scale-95 group">
                <span class="material-symbols-outlined text-lg group-hover:rotate-12 transition-transform">block</span> Block
            </button>
            <button @click="reportUser(viewedUser)" class="flex items-center justify-center gap-2 text-xs font-bold text-amber-300 bg-amber-950/20 hover:bg-amber-900/30 border border-amber-900/30 py-3.5 px-4 rounded-xl transition-all active:scale-95 group">
                <span class="material-symbols-outlined text-lg group-hover:rotate-12 transition-transform">flag</span> Report
            </button>
        </div>
    </div>
</div>

<!-- Main Profile View -->
<section x-show="currentView==='profile'" x-transition.opacity.duration.300ms class="flex-1 p-4 md:p-8 flex flex-col h-full overflow-y-auto scrollbar-hide relative bg-[#0d0d10]">
    
    <!-- Ambient Background -->
    <div class="absolute inset-0 pointer-events-none z-0">
        <div class="absolute inset-0 bg-[linear-gradient(to_bottom,rgba(255,255,255,0.03),transparent_20%)]"></div>
    </div>

    <template x-if="!isEditingProfile">
        <div class="max-w-6xl mx-auto w-full animate-fadeIn relative z-10">
            
            <!-- Hero Card -->
            <div class="relative w-full bg-[#141418] rounded-[2.5rem] border border-white/10 p-6 md:p-10 mb-8 overflow-hidden shadow-xl">

                <div class="relative z-10 flex flex-col md:flex-row items-center md:items-start gap-8">
                    <!-- Avatar with Ring -->
                    <div class="flex-shrink-0 relative">
                        <img :src="profile.avatar" alt="User Avatar" class="relative w-32 h-32 md:w-40 md:h-40 rounded-full border-4 border-[#141418] object-cover shadow-lg" />
                        <div class="absolute bottom-2 right-2 w-6 h-6 bg-emerald-500 border-4 border-[#0a0a0a] rounded-full"></div>
                    </div>

                    <div class="flex-1 text-center md:text-left w-full">
                        <div class="flex flex-col md:flex-row justify-between items-center gap-4 mb-6">
                            <div>
                                <h2 class="text-4xl md:text-5xl font-black text-white tracking-tighter drop-shadow-lg" x-text="profile.fullName"></h2>
                                <p class="text-lg text-orange-400 font-bold tracking-wide mt-1" x-text="'@' + profile.username"></p>
                            </div>
                            <button @click="startEditProfile()" class="group px-6 py-3 rounded-full bg-white/[0.04] hover:bg-white/[0.08] border border-white/10 text-white text-sm font-bold transition-all flex items-center gap-2">
                                <span class="material-symbols-outlined text-lg group-hover:-rotate-12 transition-transform text-stone-400 group-hover:text-orange-400">edit_square</span>
                                <span>Edit Profile</span>
                            </button>
                        </div>

                        <p class="text-stone-300 text-lg font-medium leading-relaxed max-w-2xl mx-auto md:mx-0 opacity-80" x-text="profile.bio || 'No bio yet. Click edit to add one!'"></p>

                        <!-- Stats Row -->
                        <div class="flex flex-wrap justify-center md:justify-start gap-4 mt-8">
                            <div class="flex items-center gap-4 px-6 py-4 rounded-2xl bg-[#18181d] border border-white/10 hover:border-white/20 transition-colors group">
                                <div class="p-3 rounded-xl bg-orange-500/10 text-orange-400 border border-orange-500/20 group-hover:scale-105 transition-transform">
                                    <span class="material-symbols-outlined">group</span>
                                </div>
                                <div class="text-left">
                                    <p class="text-2xl font-black text-white leading-none" x-text="profile.buddiesCount || 0"></p>
                                    <p class="text-[10px] uppercase tracking-wider font-bold text-stone-500 mt-1">Buddies</p>
                                </div>
                            </div>
                            
                            <div class="flex items-center gap-4 px-6 py-4 rounded-2xl bg-[#18181d] border border-white/10 hover:border-white/20 transition-colors group">
                                <div class="p-3 rounded-xl bg-blue-500/10 text-blue-400 border border-blue-500/20 group-hover:scale-105 transition-transform">
                                    <span class="material-symbols-outlined">post_add</span>
                                </div>
                                <div class="text-left">
                                    <p class="text-2xl font-black text-white leading-none" x-text="profile.postsCount || 0"></p>
                                    <p class="text-[10px] uppercase tracking-wider font-bold text-stone-500 mt-1">Posts</p>
                                </div>
                            </div>

                                      <div class="flex items-center gap-4 px-6 py-4 rounded-2xl bg-[#18181d] border border-white/10 hover:border-white/20 transition-colors group">
                                          <div class="p-3 rounded-xl bg-purple-500/10 text-purple-400 border border-purple-500/20 group-hover:scale-105 transition-transform">
                                    <span class="material-symbols-outlined">fitness_center</span>
                                </div>
                                <div class="text-left">
                                    <p class="text-2xl font-black text-white leading-none" x-text="profile.monthlyWorkoutGoal || 0"></p>
                                    <p class="text-[10px] uppercase tracking-wider font-bold text-stone-500 mt-1">Goal/Mo</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <!-- Left: Fitness Goals -->
                <div class="lg:col-span-1 space-y-8">
                    <div class="bg-[#141418] border border-white/10 rounded-[2rem] p-6 md:p-8 h-full">
                        <h3 class="text-white font-bold mb-6 flex items-center gap-3 text-lg">
                            <span class="w-8 h-8 rounded-lg bg-orange-500/10 flex items-center justify-center text-orange-500">
                                <span class="material-symbols-outlined text-lg">target</span>
                            </span>
                            Fitness Interests
                        </h3>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="tag in profile.tags" :key="tag">
                                <span class="px-4 py-2 rounded-xl bg-[#18181d] text-stone-300 border border-white/10 text-xs font-bold hover:text-white hover:border-white/20 transition-all cursor-default" x-text="tag"></span>
                            </template>
                            <template x-if="!profile.tags || profile.tags.length === 0">
                                <div class="w-full text-center py-8 opacity-50">
                                    <span class="material-symbols-outlined text-3xl text-stone-600 mb-2">sentiment_content</span>
                                    <p class="text-stone-500 italic text-sm">No interests added yet.</p>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- Right: Recent Posts -->
                <div class="lg:col-span-2">
                    <div class="bg-[#141418] border border-white/10 rounded-[2rem] p-6 md:p-8 min-h-[400px]">
                        <div class="flex items-center justify-between mb-8">
                            <h3 class="text-white font-bold flex items-center gap-3 text-lg">
                                <span class="w-8 h-8 rounded-lg bg-blue-500/10 flex items-center justify-center text-blue-500">
                                    <span class="material-symbols-outlined text-lg">history_edu</span>
                                </span>
                                Recent Activity
                            </h3>
                            <button @click="setView('feeds')" class="text-xs text-stone-400 hover:text-orange-400 font-bold transition-colors uppercase tracking-wider flex items-center gap-1">
                                <span class="material-symbols-outlined text-base">add</span>
                                New Post
                            </button>
                        </div>
                        
                        <div class="space-y-4">
                            <template x-if="!profile.posts || profile.posts.length === 0">
                                <div class="flex flex-col items-center justify-center py-16 text-center border-2 border-dashed border-white/5 rounded-3xl bg-black/20">
                                    <div class="bg-stone-900 rounded-full w-16 h-16 flex items-center justify-center mb-4 border border-white/5">
                                        <span class="material-symbols-outlined text-3xl text-stone-600">post_add</span>
                                    </div>
                                    <p class="text-white font-bold">No posts yet</p>
                                    <p class="text-stone-500 text-sm mt-1">Share your fitness journey with the community!</p>
                                    <button @click="setView('feeds')" class="mt-4 px-6 py-2 rounded-full bg-orange-600 hover:bg-orange-500 text-white text-xs font-bold transition-colors">Create First Post</button>
                                </div>
                            </template>

                            <template x-for="post in profile.posts" :key="post.id">
                                <div class="bg-[#18181d] p-6 rounded-3xl border border-white/10 hover:border-white/20 transition-all group relative overflow-hidden">
                                    <div class="flex gap-4 relative z-10">
                                        <img :src="profile.avatar" class="w-12 h-12 rounded-full object-cover border border-white/10" />
                                        <div class="flex-1 min-w-0">
                                            <div class="flex justify-between items-start mb-2">
                                                <div>
                                                    <p class="font-bold text-white text-sm" x-text="profile.fullName"></p>                                                    
                                                    <div class="flex items-center gap-2 text-[11px] text-stone-500 font-medium">
                                                        <span x-text="new Date(post.created_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })"></span>
                                                        <span class="w-1 h-1 rounded-full bg-stone-700"></span>
                                                        <span x-text="post.visibility === 'community' ? 'Community' : (post.visibility === 'buddies' ? 'Buddies' : 'Private')"></span>
                                                    </div>
                                                </div>
                                                <button @click.prevent="deletePost(post.id)" class="opacity-0 group-hover:opacity-100 p-2 rounded-full bg-black/40 text-stone-500 hover:text-red-400 hover:bg-red-950/30 transition-all" title="Delete Post">
                                                    <span class="material-symbols-outlined text-lg">delete</span>
                                                </button>
                                            </div>
                                            
                                            <p class="text-stone-300 text-sm leading-relaxed whitespace-pre-wrap" x-text="post.content"></p>
                                            
                                            <template x-if="post.image">
                                                <div class="mt-4 rounded-2xl overflow-hidden border border-white/5 bg-black/40">
                                                    <img :src="post.image" class="w-full max-h-80 object-cover hover:scale-105 transition-transform duration-700" />
                                                </div>
                                            </template>

                                            <div class="flex items-center gap-6 mt-4 pt-4 border-t border-white/5">
                                                <div class="flex items-center gap-2 text-stone-500 text-xs font-bold group/stat">
                                                    <span class="material-symbols-outlined text-lg group-hover/stat:text-orange-500 transition-colors">thumb_up</span>
                                                    <span x-text="post.like_count || 0"></span>
                                                </div>
                                                <div class="flex items-center gap-2 text-stone-500 text-xs font-bold group/stat">
                                                    <span class="material-symbols-outlined text-lg group-hover/stat:text-blue-500 transition-colors">comment</span>
                                                    <span x-text="post.comments ? post.comments.length : 0"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="bg-[#141418] border border-white/10 rounded-[2rem] p-6 md:p-8 mt-8">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-white font-bold flex items-center gap-3 text-lg">
                                <span class="w-8 h-8 rounded-lg bg-yellow-500/10 flex items-center justify-center text-yellow-500">
                                    <span class="material-symbols-outlined text-lg">star</span>
                                </span>
                                Trainer Reviews
                            </h3>
                            <button @click="loadTrainerReviews(true)" class="text-xs text-stone-400 hover:text-orange-400 font-bold transition-colors uppercase tracking-wider flex items-center gap-1">
                                <span class="material-symbols-outlined text-base">refresh</span>
                                Refresh
                            </button>
                        </div>

                        <template x-if="isLoadingTrainerReviews">
                            <div class="flex items-center justify-center py-10 text-stone-400">
                                <span class="material-symbols-outlined animate-spin mr-2">progress_activity</span>
                                Loading trainer reviews...
                            </div>
                        </template>

                        <template x-if="!isLoadingTrainerReviews && trainerReviews.length === 0">
                            <div class="flex flex-col items-center justify-center py-10 text-center border-2 border-dashed border-white/5 rounded-3xl bg-black/20">
                                <span class="material-symbols-outlined text-3xl text-stone-600 mb-2">rate_review</span>
                                <p class="text-stone-300 font-semibold">No trainer reviews yet.</p>
                                <p class="text-stone-500 text-sm mt-1">Reviews will appear here once members submit ratings.</p>
                            </div>
                        </template>

                        <div class="space-y-4" x-show="!isLoadingTrainerReviews && trainerReviews.length > 0" x-cloak>
                            <template x-for="trainerReview in trainerReviews.slice(0, 6)" :key="trainerReview.id">
                                <div class="bg-[#18181d] p-5 rounded-2xl border border-white/10 hover:border-white/20 transition-all">
                                    <div class="flex items-start gap-4">
                                        <img :src="trainerReview.picture || 'img/trainer-placeholder.jpg'" class="w-12 h-12 rounded-xl object-cover border border-white/10" :alt="trainerReview.name">
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-3">
                                                <div>
                                                    <p class="font-bold text-white text-sm" x-text="trainerReview.name"></p>
                                                    <p class="text-[11px] text-stone-500" x-text="trainerReview.specialty || 'Trainer'"></p>
                                                </div>
                                                <div class="text-right">
                                                    <div class="flex items-center justify-end gap-1">
                                                        <template x-for="starIndex in 5" :key="starIndex">
                                                            <span class="material-symbols-outlined text-sm" :class="starIndex <= Math.round(Number(trainerReview.average_rating || 0)) ? 'text-yellow-400' : 'text-stone-600'">star</span>
                                                        </template>
                                                    </div>
                                                    <p class="text-[11px] text-stone-400" x-text="`${Number(trainerReview.average_rating || 0).toFixed(1)} (${trainerReview.review_count || 0} reviews)`"></p>
                                                </div>
                                            </div>

                                            <template x-if="trainerReview.recent_reviews && trainerReview.recent_reviews.length > 0">
                                                <div class="mt-3 bg-black/20 rounded-xl border border-white/5 p-3">
                                                    <p class="text-sm text-stone-300 leading-relaxed" x-text="trainerReview.recent_reviews[0].feedback || 'Great coaching experience.'"></p>
                                                    <p class="text-[11px] text-stone-500 mt-2" x-text="`— ${trainerReview.recent_reviews[0].user_name || 'Member'}`"></p>
                                                </div>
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
    </template>

    <!-- Edit Profile Mode -->
    <template x-if="isEditingProfile">
        <div class="max-w-4xl mx-auto w-full animate-fadeIn relative z-10">
            <div class="bg-[#141418] rounded-[2.5rem] border border-white/10 shadow-xl overflow-hidden">
                
                <div class="p-8 border-b border-white/10 flex justify-between items-center bg-white/[0.02]">
                    <div>
                        <h2 class="text-3xl font-black text-white tracking-tight">Edit Profile</h2>
                        <p class="text-stone-500 text-sm mt-1">Update your personal details and goals.</p>
                    </div>
                    <button @click="cancelEditProfile()" class="p-2.5 rounded-full bg-stone-900 border border-white/5 hover:bg-white/10 text-stone-400 hover:text-white transition-all">
                        <span class="material-symbols-outlined">close</span>
                    </button>
                </div>

                <form class="p-8 space-y-10" @submit.prevent="saveProfileChanges">
                    
                    <!-- Avatar Section -->
                    <div class="flex flex-col sm:flex-row items-center gap-8 p-6 rounded-3xl bg-[#18181d] border border-white/10">
                        <div class="relative group cursor-pointer">
                            <img :src="profile.avatar" alt="User Avatar" class="relative w-32 h-32 rounded-full object-cover border-4 border-[#151515] shadow-xl" />
                            <label class="absolute inset-0 flex items-center justify-center bg-black/60 opacity-0 group-hover:opacity-100 rounded-full transition-all duration-300 backdrop-blur-sm z-10">
                                <span class="material-symbols-outlined text-white text-3xl">add_a_photo</span>
                                <input accept="image/*" type="file" class="hidden" @change="updateProfilePicture" />
                            </label>
                        </div>
                        <div class="flex-1 w-full text-center sm:text-left">
                            <h3 class="text-white font-bold text-lg">Profile Picture</h3>
                            <p class="text-stone-500 text-sm mt-1 max-w-sm">Upload a high-quality image to help your gym buddies recognize you. (Max 2MB)</p>
                        </div>
                    </div>

                    <!-- Personal Info Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="space-y-3">
                            <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Full Name</label>
                            <input type="text" class="w-full bg-[#151515] border border-white/5 rounded-2xl px-5 py-4 text-white focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/50 transition-all placeholder-stone-700 font-medium" placeholder="Your Name" x-model="profile.fullName" required>
                        </div>
                        <div class="space-y-3">
                            <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Username</label>
                            <div class="relative group">
                                <span class="absolute left-5 top-4 text-stone-500 font-bold group-focus-within:text-orange-500 transition-colors">@</span>
                                <input type="text" class="w-full bg-[#151515] border border-white/5 rounded-2xl pl-10 pr-5 py-4 text-white focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/50 transition-all placeholder-stone-700 font-medium" x-model="profile.username" required>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Bio</label>
                        <textarea rows="4" class="w-full bg-[#151515] border border-white/5 rounded-2xl px-5 py-4 text-white focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/50 transition-all placeholder-stone-700 resize-none leading-relaxed" placeholder="Share your fitness goals, favorite workouts, or a bit about yourself..." x-model="profile.bio"></textarea>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="space-y-3">
                            <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Age</label>
                            <input type="number" class="w-full bg-[#151515] border border-white/5 rounded-2xl px-5 py-4 text-white focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/50 transition-all font-medium" x-model.number="profile.age" min="13">
                        </div>
                        <div class="space-y-3 md:col-span-2">
                            <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Gender</label>
                            <div class="relative">
                                <select class="w-full bg-[#151515] border border-white/5 rounded-2xl px-5 py-4 text-white appearance-none focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/50 transition-all cursor-pointer font-medium" x-model="profile.gender">
                                    <option value="" class="bg-[#151515] text-stone-500">Select Gender</option>
                                    <option value="Male" class="bg-[#151515]">Male</option>
                                    <option value="Female" class="bg-[#151515]">Female</option>
                                    <option value="Non-binary" class="bg-[#151515]">Non-binary</option>
                                    <option value="Prefer not to say" class="bg-[#151515]">Prefer not to say</option>
                                </select>
                                <span class="material-symbols-outlined absolute right-5 top-4 text-stone-500 pointer-events-none">expand_more</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 p-6 rounded-3xl bg-[#18181d] border border-white/10">
                        <div class="space-y-3">
                             <label for="monthly_goal" class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Monthly Goal</label>
                            <div class="relative group">
                                <input type="number" id="monthly_goal" x-model.number="profile.monthlyWorkoutGoal" min="1" 
                                       class="w-full bg-[#151515] border border-white/5 text-white text-xl rounded-2xl px-5 py-4 focus:outline-none focus:border-orange-500/50 focus:ring-1 focus:ring-orange-500/20 transition-all placeholder:text-stone-700 font-black tracking-tight">
                                <span class="absolute right-5 top-1/2 -translate-y-1/2 text-stone-600 font-bold text-sm uppercase tracking-wide group-focus-within:text-orange-500/50 transition-colors">Workouts</span>
                            </div>
                        </div>
                        <div class="flex items-center text-sm text-stone-400 leading-relaxed px-2">
                            Set a target for how many gym sessions you want to crush this month. We'll track your progress!
                        </div>
                    </div>

                    <div class="space-y-3">
                        <label class="text-xs font-bold text-stone-500 uppercase tracking-wider ml-1">Interests & Tags</label>
                        <div class="w-full bg-[#151515] border border-white/5 rounded-2xl p-4 min-h-[70px] flex flex-wrap gap-2 focus-within:border-orange-500/50 focus-within:ring-1 focus-within:ring-orange-500/20 transition-all">
                            <template x-for="(tag,index) in profile.tags" :key="index">
                                <span class="bg-orange-500/10 border border-orange-500/30 text-orange-300 text-sm font-bold pl-3 pr-2 py-1.5 rounded-lg flex items-center gap-1">
                                    <span x-text="tag"></span>
                                    <button type="button" class="hover:text-white hover:bg-orange-500/20 rounded p-0.5 transition-all" @click="removeTag(index)">
                                        <span class="material-symbols-outlined text-sm block">close</span>
                                    </button>
                                </span>
                            </template>
                            <input type="text" 
                                class="bg-transparent border-0 text-white placeholder-stone-600 focus:ring-0 text-sm flex-1 min-w-[150px] font-medium" 
                                placeholder="Add interest (Press Enter)" 
                                x-model="newTag" 
                                @keydown.enter.prevent="addTag" 
                                @keydown.backspace="if(newTag === '') removeTag(profile.tags.length - 1)"
                            />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-4 pt-6 border-t border-white/5">
                        <button type="button" @click="cancelEditProfile()" class="px-8 py-4 rounded-xl text-stone-400 font-bold hover:text-white hover:bg-white/5 transition-all">Cancel</button>
                        
                        <button type="submit" :disabled="isSavingProfile" 
                            class="bg-orange-600 hover:bg-orange-500 text-white font-bold py-4 px-10 rounded-xl transition-all disabled:opacity-50 disabled:scale-100 flex items-center gap-3 relative overflow-hidden group">
                            <template x-if="isSavingProfile">
                                <span class="material-symbols-outlined animate-spin text-xl">progress_activity</span>
                            </template>
                            <span x-text="isSavingProfile ? 'Saving Changes...' : 'Save Profile'" class="relative z-10"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</section>