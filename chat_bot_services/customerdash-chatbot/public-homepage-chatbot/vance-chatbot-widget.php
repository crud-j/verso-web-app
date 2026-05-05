<?php
// chat_bot_services/public-homepage-chatbot/vance-chatbot-widget.php
if (session_status() === PHP_SESSION_NONE) session_start();
?>

<style>
    :root { --verso-accent: #ea580c; }

    .verso-chat-scroll::-webkit-scrollbar { width: 4px; }
    .verso-chat-scroll::-webkit-scrollbar-track { background: transparent; }
    .verso-chat-scroll::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.08); border-radius: 10px; }
    .verso-chat-scroll::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.15); }

    @keyframes chatSlideIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
    .chat-msg-in { animation: chatSlideIn 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards; }

    .verso-typing-dot { animation: versoBounce 1.4s infinite ease-in-out both; }
    .verso-typing-dot:nth-child(1) { animation-delay: -0.32s; }
    .verso-typing-dot:nth-child(2) { animation-delay: -0.16s; }
    @keyframes versoBounce { 0%, 80%, 100% { transform: scale(0); opacity: 0.4; } 40% { transform: scale(1); opacity: 1; } }

    @keyframes versoPulseRing { 0% { transform: scale(1); opacity: 0.4; } 100% { transform: scale(1.5); opacity: 0; } }
    .verso-fab-ring { animation: versoPulseRing 2.5s cubic-bezier(0.4, 0, 0.6, 1) infinite; }
</style>

<!-- Main Widget -->
<div x-data="versoChatbot()" class="fixed bottom-6 right-6 z-[9999] font-sans antialiased" id="verso-chatbot" x-cloak>

    <!-- Chat Window -->
    <div x-show="isOpen"
         x-transition:enter="transition ease-out duration-400"
         x-transition:enter-start="opacity-0 translate-y-8 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 translate-y-8 scale-95"
         class="w-[92vw] sm:w-[400px] h-[580px] max-h-[80vh] flex flex-col bg-[#0a0a0a] border border-white/[0.08] rounded-[16px] shadow-[0_25px_60px_-15px_rgba(0,0,0,0.7)] overflow-hidden mb-4">

        <!-- Header -->
        <div class="px-5 py-4 flex items-center gap-3.5 border-b border-white/[0.06] bg-[#0a0a0a] shrink-0">
            <div class="relative">
                <div class="w-10 h-10 rounded-[10px] bg-gradient-to-br from-orange-600 to-red-600 flex items-center justify-center text-white shadow-lg shadow-orange-900/30">
                    <span class="material-symbols-outlined text-[22px]">smart_toy</span>
                </div>
                <div class="absolute -bottom-0.5 -right-0.5 w-3 h-3 bg-emerald-500 border-2 border-[#0a0a0a] rounded-full"></div>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="font-bold text-white text-[15px] leading-tight tracking-tight">Verso AI</h3>
                <p class="text-[11px] text-emerald-400/80 font-medium mt-0.5 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    Always online
                </p>
            </div>
            <div class="flex items-center gap-0.5">
                <button @click="clearChat()" class="p-2 text-stone-500 hover:text-white rounded-lg hover:bg-white/5 transition-colors" title="New Chat">
                    <span class="material-symbols-outlined text-[18px]">refresh</span>
                </button>
                <button @click="isOpen = false" class="p-2 text-stone-500 hover:text-white rounded-lg hover:bg-white/5 transition-colors" title="Close">
                    <span class="material-symbols-outlined text-[18px]">close</span>
                </button>
            </div>
        </div>

        <!-- Messages Area -->
        <div x-ref="messages" class="flex-1 overflow-y-auto px-5 py-5 space-y-5 verso-chat-scroll bg-[#0a0a0a]">
            <template x-for="msg in messages" :key="msg.id">
                <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start items-end gap-2'" class="chat-msg-in">
                    <template x-if="msg.role === 'assistant'">
                        <div class="w-6 h-6 rounded-md bg-white/[0.06] flex items-center justify-center text-stone-500 shrink-0 border border-white/[0.06]">
                            <span class="material-symbols-outlined text-[13px]">smart_toy</span>
                        </div>
                    </template>
                    <div :class="msg.role === 'user'
                        ? 'bg-orange-600 text-white rounded-[12px] rounded-br-[4px]'
                        : 'bg-white/[0.04] border border-white/[0.06] text-stone-300 rounded-[12px] rounded-bl-[4px]'"
                         class="max-w-[80%] px-4 py-3 text-[13.5px] leading-[1.65] relative group">
                        <div x-html="formatMessage(msg.content)"></div>
                        <div class="absolute -bottom-4.5 text-[10px] text-stone-600 opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap"
                             :class="msg.role === 'user' ? 'right-0' : 'left-0'"
                             x-text="msg.time"></div>
                    </div>
                </div>
            </template>

            <!-- Typing Indicator -->
            <div x-show="isTyping" class="flex items-end gap-2 chat-msg-in">
                <div class="w-6 h-6 rounded-md bg-white/[0.06] flex items-center justify-center text-stone-500 shrink-0 border border-white/[0.06]">
                    <span class="material-symbols-outlined text-[13px]">smart_toy</span>
                </div>
                <div class="bg-white/[0.04] border border-white/[0.06] px-4 py-3.5 rounded-[12px] rounded-bl-[4px] flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-stone-500 verso-typing-dot"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-stone-500 verso-typing-dot"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-stone-500 verso-typing-dot"></span>
                </div>
            </div>
            <div class="h-2"></div>
        </div>

        <!-- Bottom Input Area -->
        <div class="px-4 pb-4 pt-2 bg-[#0a0a0a] border-t border-white/[0.04] shrink-0">
            <!-- Quick Replies -->
            <div x-show="quickReplies.length > 0 && !isTyping"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="flex gap-2 overflow-x-auto scrollbar-none pb-3 -mx-1 px-1">
                <template x-for="chip in quickReplies" :key="chip">
                    <button @click="setInput(chip)"
                            class="whitespace-nowrap px-3 py-1.5 rounded-[8px] border border-white/[0.08] bg-white/[0.03] text-[12px] font-medium text-stone-400 hover:text-white hover:border-orange-500/40 hover:bg-orange-500/10 transition-all active:scale-95">
                        <span x-text="chip"></span>
                    </button>
                </template>
            </div>

            <!-- Input Bar -->
            <form @submit.prevent="sendMessage()" class="relative">
                <div class="flex items-center bg-white/[0.04] border border-white/[0.08] rounded-[10px] focus-within:border-orange-500/50 focus-within:bg-white/[0.06] transition-all">
                    <input x-model="input"
                           @keydown.enter.prevent="sendMessage()"
                           placeholder="Ask about pricing, schedule, trainers..."
                           class="w-full bg-transparent text-white placeholder-stone-600 pl-4 pr-2 py-3 focus:outline-none text-[13.5px]"
                           maxlength="500">
                    <button type="submit"
                            :disabled="!input.trim() || isTyping"
                            class="mr-2 p-2 rounded-[8px] text-stone-500 hover:text-white hover:bg-orange-600 disabled:opacity-20 disabled:hover:bg-transparent disabled:hover:text-stone-500 transition-all flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-[18px]">arrow_upward</span>
                    </button>
                </div>
            </form>
            <p class="text-center text-[10px] text-stone-600 mt-2.5">Powered by <span class="font-semibold text-stone-500">Verso AI</span></p>
        </div>
    </div>

    <!-- Floating Action Button -->
    <button @click="toggleChat()"
            x-show="!isOpen"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="scale-0 opacity-0"
            x-transition:enter-end="scale-100 opacity-100"
            class="group relative w-14 h-14 flex items-center justify-center"
            aria-label="Open chat">
        <span class="absolute inset-0 rounded-[14px] bg-orange-600/30 verso-fab-ring" x-show="hasUnread"></span>
        <div class="relative w-full h-full rounded-[14px] bg-gradient-to-br from-orange-600 to-red-600 flex items-center justify-center text-white shadow-[0_8px_25px_-5px_rgba(234,88,12,0.4)] border border-white/10 group-hover:scale-105 group-active:scale-95 transition-transform">
            <span class="material-symbols-outlined text-[26px]">chat</span>
        </div>
        <div class="absolute -top-1 -right-1 w-5 h-5 bg-red-500 rounded-full border-2 border-[#0a0a0a] flex items-center justify-center"
             x-show="hasUnread"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="scale-0"
             x-transition:enter-end="scale-100">
            <span class="text-[10px] font-bold text-white leading-none" x-text="unreadCount"></span>
        </div>
    </button>
</div>

<script>
function versoChatbot() {
    return {
        isOpen: false,
        isTyping: false,
        input: '',
        messages: [],
        csrfToken: '<?= $csrf_token ?? '' ?>',
        _nextId: 0,
        hasUnread: false,
        unreadCount: 0,
        quickReplies: ['Pricing Plans', 'Coaching Packages', 'Location & Hours', 'Membership Benefits'],

        init() {
            this.addMessage('assistant', "Hi! I'm **Verso AI**, your personal gym assistant. Ask me anything about memberships, pricing, trainers, or schedules. How can I help?");
        },

        getNextId() { return ++this._nextId; },

        toggleChat() {
            this.isOpen = true;
            this.hasUnread = false;
            this.unreadCount = 0;
        },

        setInput(text) {
            this.input = text;
            this.sendMessage();
        },

        addMessage(role, content) {
            this.messages.push({
                id: this.getNextId(),
                role: role,
                content: content,
                time: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
            });
            if (role === 'assistant' && !this.isOpen) {
                this.hasUnread = true;
                this.unreadCount++;
            }
            this.scrollToBottom();
        },

        clearChat() {
            this.messages = [];
            this.quickReplies = ['Pricing Plans', 'Coaching Packages', 'Location & Hours', 'Membership Benefits'];
            this.addMessage('assistant', "Chat cleared! What would you like to know about Verso Gym?");
        },

        async sendMessage() {
            if (!this.input.trim() || this.isTyping) return;
            const userMsg = this.input.trim();

            this.addMessage('user', userMsg);
            this.input = '';
            this.quickReplies = [];
            this.isTyping = true;
            this.scrollToBottom();

            // Build history with correct role mapping (assistant -> model for Gemini API)
            const history = this.messages.slice(1, -1).map(m => ({
                role: m.role === 'assistant' ? 'model' : 'user',
                text: m.content
            }));

            try {
                const res = await fetch('chat_bot_services/customerdash-chatbot/gemini-chatbot.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        prompt: userMsg,
                        history: history,
                        csrf_token: this.csrfToken
                    })
                });

                const data = await res.json();
                this.isTyping = false;

                if (data.error) {
                    this.addMessage('assistant', data.error);
                    return;
                }

                this.addMessage('assistant', data.text || "Sorry, I couldn't process that. Please try again.");

                if (data.quick_replies && data.quick_replies.length > 0) {
                    this.quickReplies = data.quick_replies;
                }
            } catch (err) {
                this.isTyping = false;
                this.addMessage('assistant', "I'm having connection issues right now. Please try again in a moment.");
            }
        },

        scrollToBottom() {
            this.$nextTick(() => {
                if (this.$refs.messages) {
                    this.$refs.messages.scrollTo({ top: this.$refs.messages.scrollHeight, behavior: 'smooth' });
                }
            });
        },

        formatMessage(text) {
            if (!text) return '';
            let f = text;
            f = f.replace(/\*\*(.*?)\*\*/g, '<strong class="font-semibold text-white">$1</strong>');
            f = f.replace(/`button:([^`]+)`/g, (match, btnText) =>
                `<button onclick="document.querySelector('#booking').scrollIntoView({behavior:'smooth'})"
                    class="mt-3 w-full text-white text-[12px] font-semibold py-2.5 px-4 rounded-[8px] bg-orange-600 hover:bg-orange-500 transition-colors flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-[15px]">calendar_month</span> ${btnText}
                </button>`
            );
            f = f.replace(/\n/g, '<br>');
            return f;
        }
    }
}
</script>
