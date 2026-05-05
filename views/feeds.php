<!-- Feeds Section -->
<section x-show="currentView==='feeds' && profile.membershipStatus === 'active'" 
         x-transition:enter="transition ease-out duration-500" 
         x-transition:enter-start="opacity-0 translate-y-4" 
         x-transition:enter-end="opacity-100 translate-y-0" 
         class="flex-1 overflow-y-auto scrollbar-hide space-y-8 pb-20 p-4 md:p-8 relative" 
         x-cloak>

    <!-- Ambient Background -->
    <div class="fixed inset-0 pointer-events-none z-0">
        <div class="absolute top-[20%] left-[10%] w-[500px] h-[500px] bg-orange-900/10 rounded-full blur-[120px] mix-blend-screen"></div>
        <div class="absolute bottom-[20%] right-[10%] w-[600px] h-[600px] bg-blue-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
    </div>

    <!-- Create Post Card -->
    <div class="relative z-10 max-w-3xl mx-auto w-full">
        <div class="bg-[#0a0a0a]/60 backdrop-blur-xl rounded-[2rem] p-6 md:p-8 border border-white/10 shadow-2xl relative overflow-hidden group focus-within:border-orange-500/30 transition-colors duration-300">
            <!-- Glow effect on focus -->
            <div class="absolute inset-0 bg-gradient-to-br from-orange-500/5 to-transparent opacity-0 group-focus-within:opacity-100 transition-opacity pointer-events-none"></div>

            <div class="flex gap-5 relative z-10">
                <img alt="User Avatar" class="w-14 h-14 rounded-full border-2 border-stone-800 object-cover shadow-lg" :src="profile.avatar" />
                
                <div class="flex-1 relative">
                    <textarea x-model="newFeedPost" 
                        class="w-full bg-transparent border-none p-0 text-lg text-white placeholder-stone-500 focus:ring-0 resize-none leading-relaxed min-h-[80px]" 
                        placeholder="What's on your mind, fitness warrior?" rows="2"></textarea>
                    
                    <!-- Image Preview -->
                    <template x-if="selectedImagePreview">
                        <div class="relative mt-4 inline-block group/img">
                            <img :src="selectedImagePreview" class="h-32 w-auto object-cover rounded-2xl border border-white/10 shadow-lg" alt="Image preview" />
                            <button @click="removeSelectedImage" class="absolute -top-2 -right-2 bg-stone-900 text-stone-400 hover:text-white hover:bg-red-500 rounded-full p-1.5 border border-white/10 shadow-sm transition-all opacity-0 group-hover/img:opacity-100">
                                <span class="material-symbols-outlined text-sm font-bold block">close</span>
                            </button>
                        </div>
                    </template>
                    
                    <!-- Link Input -->
                    <template x-if="showLinkInput">
                        <div class="relative mt-4" x-transition.opacity>
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-orange-500 material-symbols-outlined text-lg">link</span>
                            <input type="url" x-model="linkUrl" class="w-full bg-black/30 border border-white/10 rounded-xl py-3 pl-12 pr-4 text-sm text-white placeholder-stone-600 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 transition-all font-mono" placeholder="Paste your link here...">
                        </div>
                    </template>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="flex flex-col sm:flex-row justify-between items-center mt-6 pt-4 border-t border-white/5 gap-4 relative z-10">
                <div class="flex items-center gap-2 w-full sm:w-auto overflow-x-auto overflow-y-visible scrollbar-hide">
                    <input type="file" x-ref="image_file" class="hidden" @change="handleImageChange($event)" accept="image/jpeg,image/png,image/gif,image/webp">
                    
                    <button type="button" class="flex items-center gap-2 px-4 py-2 rounded-full text-stone-400 hover:text-green-400 hover:bg-green-500/10 transition-all bg-white/[0.02] border border-white/5" @click.prevent="$refs.image_file.click()">
                        <span class="material-symbols-outlined text-xl">add_photo_alternate</span>
                        <span class="text-xs font-bold">Photo</span>
                    </button>
                    
                    <button type="button" class="flex items-center gap-2 px-4 py-2 rounded-full text-stone-400 hover:text-blue-400 hover:bg-blue-500/10 transition-all bg-white/[0.02] border border-white/5" @click.prevent="toggleLinkInput()">
                        <span class="material-symbols-outlined text-xl">link</span>
                        <span class="text-xs font-bold">Link</span>
                    </button>

                    <!-- Visibility Dropdown -->
                    <div class="relative" x-data="{ open: false }">
                        <button @click="open = !open" type="button" 
                            class="flex items-center gap-2 px-4 py-2 rounded-full bg-white/[0.02] text-xs font-bold text-stone-400 hover:text-white hover:bg-white/5 transition-all border border-white/5">
                            <span class="material-symbols-outlined text-lg" 
                                x-text="newPostVisibility === 'community' ? 'public' : (newPostVisibility === 'buddies' ? 'group' : 'lock')">
                            </span>
                            <span x-text="newPostVisibility === 'community' ? 'Public' : (newPostVisibility === 'buddies' ? 'Buddies' : 'Private')"></span>
                            <span class="material-symbols-outlined text-sm">expand_more</span>
                        </button>
                        
                        <div x-show="open" 
                             @click.away="open = false" 
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 translate-y-2"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="absolute top-full left-0 mt-2 w-56 bg-[#1a1a1a] border border-white/10 rounded-2xl shadow-2xl z-30 overflow-hidden backdrop-blur-xl">
                             
                            <a @click.prevent="newPostVisibility = 'community'; open = false" href="#" class="flex items-center gap-3 px-4 py-3.5 hover:bg-white/5 transition-colors group">
                                <div class="w-8 h-8 rounded-full bg-stone-800 flex items-center justify-center text-stone-400 group-hover:bg-orange-500 group-hover:text-white transition-colors">
                                    <span class="material-symbols-outlined text-lg">public</span> 
                                </div>
                                <div><span class="block text-sm font-bold text-white">Community</span><span class="text-[10px] text-stone-500 font-medium uppercase tracking-wider">Visible to everyone</span></div>
                            </a>
                            
                            <a @click.prevent="newPostVisibility = 'buddies'; open = false" href="#" class="flex items-center gap-3 px-4 py-3.5 hover:bg-white/5 transition-colors group border-t border-white/5">
                                <div class="w-8 h-8 rounded-full bg-stone-800 flex items-center justify-center text-stone-400 group-hover:bg-blue-500 group-hover:text-white transition-colors">
                                    <span class="material-symbols-outlined text-lg">group</span> 
                                </div>
                                <div><span class="block text-sm font-bold text-white">Buddies Only</span><span class="text-[10px] text-stone-500 font-medium uppercase tracking-wider">Visible to friends</span></div>
                            </a>
                            
                            <a @click.prevent="newPostVisibility = 'me'; open = false" href="#" class="flex items-center gap-3 px-4 py-3.5 hover:bg-white/5 transition-colors group border-t border-white/5">
                                <div class="w-8 h-8 rounded-full bg-stone-800 flex items-center justify-center text-stone-400 group-hover:bg-stone-600 group-hover:text-white transition-colors">
                                    <span class="material-symbols-outlined text-lg">lock</span> 
                                </div>
                                <div><span class="block text-sm font-bold text-white">Only Me</span><span class="text-[10px] text-stone-500 font-medium uppercase tracking-wider">Private draft</span></div>
                            </a>
                        </div>
                    </div>
                </div>

                <button @click="postFeed()" :disabled="(!newFeedPost.trim() && !selectedImageFile)" 
                    class="w-full sm:w-auto bg-gradient-to-r from-orange-600 to-amber-600 text-white font-bold py-2.5 px-8 rounded-full shadow-[0_0_20px_-5px_rgba(234,88,12,0.4)] hover:shadow-[0_0_30px_-5px_rgba(234,88,12,0.6)] hover:scale-105 active:scale-95 transition-all disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 flex items-center justify-center gap-2">
                    <span>Post</span>
                    <span class="material-symbols-outlined text-lg">send</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Feed Posts -->
    <div class="max-w-3xl mx-auto w-full space-y-6 relative z-10">
        <template x-for="(post,index) in feedPosts" :key="index">
            <div class="bg-[#0a0a0a]/40 backdrop-blur-md rounded-[2.5rem] border border-white/5 overflow-hidden hover:border-white/10 transition-all duration-300 shadow-xl group">
                
                <div class="p-6 md:p-8 pb-4">
                    <div class="flex items-start gap-4">
                        <div class="relative cursor-pointer group/avatar" @click="viewUserProfile(post.author_id || post.user_id)">
                             <div class="absolute -inset-0.5 bg-gradient-to-br from-orange-500 to-amber-500 rounded-full blur opacity-0 group-hover/avatar:opacity-50 transition duration-500"></div>
                             <img :alt="post.author_name" class="relative w-12 h-12 rounded-full object-cover border-2 border-[#1a1a1a]" :src="post.author_avatar" />
                             <!-- Online/Status Indicator (Mocked as online for visual) -->
                             <span class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-emerald-500 border-2 border-[#1a1a1a] rounded-full"></span>
                        </div>
                        
                        <div class="flex-1 min-w-0 pt-1">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="font-bold text-white text-base cursor-pointer hover:text-orange-400 transition-colors truncate" x-text="post.author_name" @click="viewUserProfile(post.author_id || post.user_id)"></h3>
                                    <div class="flex items-center gap-2 text-xs font-medium text-stone-500 mt-0.5">
                                        <span x-text="post.timeAgo"></span>
                                        <span class="w-1 h-1 rounded-full bg-stone-700"></span>
                                        <div class="flex items-center gap-1 bg-white/5 px-2 py-0.5 rounded-full border border-white/5">
                                            <span class="material-symbols-outlined text-[10px]" x-text="post.visibility === 'community' ? 'public' : (post.visibility === 'buddies' ? 'group' : 'lock')"></span>
                                            <span x-text="post.visibility === 'community' ? 'Public' : (post.visibility === 'buddies' ? 'Buddies' : 'Private')"></span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="relative" x-data="{ open: false }">
                                    <template x-if="post.author_id === currentUserId">
                                        <button @click.prevent="deletePost(post.id)" class="opacity-0 group-hover:opacity-100 transition-opacity p-2 rounded-full text-stone-500 hover:text-red-400 hover:bg-red-500/10" title="Delete Post">
                                            <span class="material-symbols-outlined">delete</span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4 pl-[calc(3rem+1rem)]">
                        <p class="text-stone-200 whitespace-pre-line text-[15px] leading-relaxed font-light" x-text="post.content"></p>
                    </div>
                </div>

                <template x-if="post.image">
                    <div class="px-6 md:px-8 pb-6 pl-[calc(3rem+1.5rem+1.5rem)]">
                        <div class="rounded-2xl overflow-hidden border border-white/5 bg-black/50 shadow-inner">
                            <img :src="post.image" alt="Post image" class="w-full h-auto max-h-[500px] object-cover hover:scale-[1.02] transition-transform duration-500" loading="lazy" />
                        </div>
                    </div>
                </template>

                <div class="px-6 md:px-8 py-4 bg-white/[0.01] border-t border-white/5">
                     <div class="flex justify-between items-center pb-4 text-xs font-bold text-stone-500 mb-4 border-b border-white/5" x-show="post.like_count > 0 || post.comments.length > 0">
                        <div class="flex items-center gap-1.5" x-show="post.like_count > 0">
                           <div class="bg-gradient-to-br from-orange-500 to-amber-500 p-1 rounded-full flex items-center justify-center w-5 h-5 shadow-lg shadow-orange-500/20">
                             <span class="material-symbols-outlined text-[10px] text-white">thumb_up</span>
                           </div>
                           <span class="text-stone-300" x-text="post.like_count"></span> <span class="font-normal">Likes</span>
                        </div>
                        <div x-show="post.comments.length > 0" class="hover:text-stone-300 cursor-pointer transition-colors" @click.prevent="toggleCommentSection(post)">
                           <span class="text-stone-300" x-text="post.comments.length"></span> <span class="font-normal">comments</span>
                        </div>
                     </div>

                     <div class="grid grid-cols-3 gap-2">
                        <button @click.prevent="toggleLike(post)" 
                          class="flex items-center justify-center gap-2 py-2.5 rounded-xl transition-all active:scale-95 hover:bg-white/5 group/btn"
                          :class="{'text-orange-500': post.is_liked_by_user, 'text-stone-400': !post.is_liked_by_user}">
                          <span class="material-symbols-outlined text-xl transition-transform group-hover/btn:scale-110 group-hover/btn:-rotate-12" :class="{'font-filled drop-shadow-md': post.is_liked_by_user}">thumb_up</span>
                          <span class="font-bold text-sm">Like</span>
                        </button>
                        
                        <button @click.prevent="toggleCommentSection(post)" class="flex items-center justify-center gap-2 py-2.5 rounded-xl text-stone-400 hover:text-blue-400 hover:bg-blue-500/5 transition-all active:scale-95 group/btn">
                          <span class="material-symbols-outlined text-xl transition-transform group-hover/btn:scale-110">chat_bubble</span>
                          <span class="font-bold text-sm">Comment</span>
                        </button>
                        
                        <button @click.prevent="alert('Share not implemented')" class="flex items-center justify-center gap-2 py-2.5 rounded-xl text-stone-400 hover:text-green-400 hover:bg-green-500/5 transition-all active:scale-95 group/btn">
                          <span class="material-symbols-outlined text-xl transition-transform group-hover/btn:scale-110">share</span>
                          <span class="font-bold text-sm">Share</span>
                        </button>
                     </div>
                </div>

                <!-- Comments Section -->
                <div x-show="post.showComments" 
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="opacity-0 -translate-y-2"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     class="bg-[#050505]/50 border-t border-white/5 p-6 space-y-5">
                    
                    <template x-for="(comment, commentIndex) in post.comments" :key="commentIndex">
                      <div class="flex gap-4 group/comment">
                        <img :alt="comment.author" :src="comment.avatar" class="w-8 h-8 rounded-full object-cover border border-white/10 flex-shrink-0" />
                        <div class="flex-1">
                           <div class="bg-[#1a1a1a] border border-white/5 rounded-2xl rounded-tl-none px-4 py-3 inline-block max-w-full">
                             <div class="flex items-center gap-2 mb-1">
                                <span class="font-bold text-xs text-white cursor-pointer hover:underline hover:text-orange-400" x-text="comment.author"></span>
                                <span class="text-[10px] text-stone-500" x-text="comment.timeAgo"></span>
                             </div>
                             <p class="text-sm text-stone-300 leading-snug" x-text="comment.content"></p>
                           </div>
                           
                           <div class="flex items-center gap-4 mt-1.5 ml-2 opacity-0 group-hover/comment:opacity-100 transition-opacity">
                             <button class="text-[10px] font-bold text-stone-500 hover:text-stone-300 transition-colors">Like</button>
                             <button class="text-[10px] font-bold text-stone-500 hover:text-stone-300 transition-colors">Reply</button>
                           </div>
                        </div>
                      </div>
                    </template>

                    <!-- Add Comment Input -->
                    <div class="flex gap-3 items-end pt-2">
                      <img alt="User Avatar" class="w-8 h-8 rounded-full object-cover mb-1 border border-stone-700" :src="profile.avatar" />
                      <div class="flex-1 relative group/input">
                        <textarea x-model="post.newComment" 
                          @keydown.enter.prevent="addComment(post)" 
                          rows="1" 
                          class="w-full bg-[#151515] border border-white/10 rounded-2xl py-3 pl-4 pr-12 text-sm text-white placeholder-stone-600 focus:ring-1 focus:ring-orange-500/50 focus:border-orange-500/50 transition-all resize-none overflow-hidden leading-relaxed shadow-inner" 
                          placeholder="Write a comment..." 
                          style="min-height: 44px;"></textarea>
                        
                        <button @click.prevent="addComment(post)" 
                          class="absolute right-2 bottom-1.5 p-1.5 rounded-full text-stone-500 hover:text-orange-500 hover:bg-orange-500/10 transition-colors disabled:opacity-30 disabled:cursor-not-allowed"
                          :disabled="!post.newComment">
                          <span class="material-symbols-outlined text-xl">send</span>
                        </button>
                      </div>
                    </div>
                </div>

            </div>
        </template>
        
         <!-- Infinite Scroll Sentinel & Loading -->
        <div x-show="feedPosts.length > 0" class="py-12">
            <div x-show="isLoadingFeed" class="flex justify-center items-center">
                <div class="w-10 h-10 border-4 border-t-orange-500 border-stone-800 rounded-full animate-spin"></div>
            </div>
            <div x-show="!isLoadingFeed && !noMorePosts" x-intersect:enter="loadFeedPosts()" class="h-4"></div>
            <div x-show="noMorePosts" class="text-center">
                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/5">
                    <span class="material-symbols-outlined text-orange-500 text-lg">check_circle</span>
                    <span class="text-xs font-bold text-stone-500 uppercase tracking-widest">All Caught Up</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Empty State -->
    <template x-if="feedPosts.length === 0">
        <div class="flex flex-col items-center justify-center py-24 text-center">
            <div class="w-24 h-24 bg-gradient-to-br from-stone-800 to-black rounded-[2rem] flex items-center justify-center mb-6 border border-white/5 shadow-2xl relative group">
                <div class="absolute inset-0 bg-orange-500/20 blur-xl opacity-0 group-hover:opacity-100 transition-opacity rounded-[2rem]"></div>
                <span class="material-symbols-outlined text-5xl text-stone-600 group-hover:text-stone-400 transition-colors relative z-10">feed</span>
            </div>
            <h3 class="text-2xl font-black text-white">No posts yet</h3>
            <p class="text-stone-500 mt-2 font-medium max-w-xs mx-auto">Be the first to share your fitness journey with the community!</p>
        </div>
    </template>
</section>

<!-- Locked State -->
<div x-show="currentView==='feeds' && profile.membershipStatus !== 'active'" class="flex-1 p-8 flex items-center justify-center h-full relative" x-cloak>
  <div class="absolute inset-0 pointer-events-none">
     <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-orange-900/10 rounded-full blur-[150px] mix-blend-screen"></div>
  </div>

  <div class="bg-[#0a0a0a]/80 backdrop-blur-[50px] rounded-[3rem] p-12 max-w-lg w-full text-center border border-white/10 shadow-2xl relative overflow-hidden z-10">
    <div class="absolute top-0 right-0 w-64 h-64 bg-orange-600/10 blur-[80px] rounded-full pointer-events-none"></div>
    <div class="absolute bottom-0 left-0 w-64 h-64 bg-blue-600/10 blur-[80px] rounded-full pointer-events-none"></div>

    <div class="w-24 h-24 bg-gradient-to-br from-[#1a1a1a] to-black rounded-[2rem] flex items-center justify-center mx-auto mb-8 shadow-inner border border-white/5 relative group">
        <div class="absolute inset-0 bg-orange-500/20 blur-xl opacity-0 group-hover:opacity-100 transition-opacity rounded-[2rem]"></div>
        <span class="material-symbols-outlined text-5xl text-orange-500 drop-shadow-md relative z-10">lock</span>
    </div>
    
    <h3 class="text-3xl font-black text-white mb-4 tracking-tight">Members Only</h3>
    <p class="text-stone-400 mb-10 leading-relaxed font-medium text-lg">The Community Feed is an exclusive space for active members to share progress, tips, and motivation.</p>
    
    <button @click="setView('membership')" class="w-full bg-gradient-to-r from-orange-600 to-amber-600 text-white font-bold py-4 px-6 rounded-2xl shadow-[0_0_30px_-5px_rgba(234,88,12,0.4)] hover:shadow-[0_0_40px_-5px_rgba(234,88,12,0.6)] hover:scale-[1.02] active:scale-[0.98] transition-all flex items-center justify-center gap-3 group">
      <span>Unlock Access</span>
      <span class="material-symbols-outlined group-hover:translate-x-1 transition-transform">arrow_forward</span>
    </button>
  </div>
</div>