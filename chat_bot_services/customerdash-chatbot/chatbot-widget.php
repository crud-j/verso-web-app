<?php
// chatbot-widget.php
// This file is included in customerdash.php
// It contains the HTML and Alpine.js for the chatbot UI.
// Note: The stylesheet is linked for custom scrollbars and keyframe animations.
?>
<div
    x-data="versoChatbot()"
    x-init="init()"
    class="fixed bottom-6 right-6 md:bottom-8 md:right-8 z-[999]"
>
    <!-- Chat Window -->
    <div
        x-show="isOpen"
        x-transition:enter="transition ease-out duration-300 transform"
        x-transition:enter-start="opacity-0 scale-90"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-200 transform"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
        class="chatbot-window fixed inset-0 md:inset-auto md:bottom-[90px] md:right-8 w-full md:w-[440px] h-full md:h-[75vh] md:max-h-[720px] flex flex-col rounded-none md:rounded-2xl shadow-2xl overflow-hidden"
        x-cloak
    >
        <!-- Header -->
        <header class="flex-shrink-0 flex items-center justify-between p-4 bg-gradient-to-r from-orange-500 to-orange-700 text-white shadow-md">
            <div class="flex items-center gap-3">
                <div class="relative">
                    <img src="img/versogym_logo_2024_dark.png" alt="Verso Gym Logo" class="w-10 h-10 rounded-full border-2 border-white/50">
                    <span class="absolute bottom-0 right-0 w-3 h-3 bg-green-400 border-2 border-orange-600 rounded-full"></span>
                </div>
                <div>
                    <h3 class="text-lg font-bold">Verso AI Assistant</h3>
                    <p class="text-xs text-white/80">Online</p>
                </div>
            </div>
            <button @click="isOpen = false" class="p-2 rounded-full text-white/80 hover:text-white hover:bg-black/20 transition-colors" aria-label="Close chat">
                <span class="material-symbols-outlined text-2xl">close</span>
            </button>
        </header>

        <!-- Message History -->
        <div x-ref="messages" class="flex-1 p-4 md:p-6 space-y-6 overflow-y-auto chatbot-messages">
            <template x-for="(message, index) in history" :key="index">
                <div :class="message.role === 'user' ? 'flex justify-end' : 'flex justify-start items-end gap-2'">
                    <!-- AI Avatar -->
                    <img x-show="message.role === 'model'" src="img/versogym_logo_2024_dark.png" class="w-8 h-8 rounded-full flex-shrink-0" alt="AI Avatar">

                    <div :class="{
                        'bg-gradient-to-br from-orange-500 to-red-600 text-white rounded-2xl rounded-br-lg': message.role === 'user',
                        'bg-white/5 border border-white/10 backdrop-blur-xl text-gray-200 rounded-2xl rounded-bl-lg': message.role === 'model'
                    }" class="p-3 max-w-sm md:max-w-md shadow-md">
                        <div class="chatbot-message-content text-sm" x-html="formatMessage(message.text)"></div>
                    </div>
                </div>
            </template>

            <!-- Typing Indicator -->
            <div x-show="isLoading" x-transition class="flex items-end gap-2">
                <img src="img/versogym_logo_2024_dark.png" class="w-8 h-8 rounded-full flex-shrink-0" alt="AI Avatar">
                <div class="bg-white/5 border border-white/10 backdrop-blur-xl p-3 rounded-2xl rounded-bl-lg shadow-md">
                    <div class="flex items-center gap-2">
                        <span class="text-gray-400 text-sm italic mr-2">Verso AI is thinking...</span>
                        <span class="chatbot-dot" style="animation-delay: -0.3s;"></span>
                        <span class="chatbot-dot" style="animation-delay: -0.15s;"></span>
                        <span class="chatbot-dot"></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Suggested Prompts -->
        <div x-show="!isLoading && history.length <= 2" class="p-4 border-t border-white/10" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                <button @click="sendSuggestedPrompt('What are your membership plans?')" class="text-sm text-left p-3 rounded-lg bg-white/5 border border-white/10 hover:bg-white/10 transition-colors">
                    <strong class="font-semibold text-white">Membership Plans</strong>
                    <p class="text-gray-400">What are the available options?</p>
                </button>
                <button @click="sendSuggestedPrompt('Can you suggest a workout for beginners?')" class="text-sm text-left p-3 rounded-lg bg-white/5 border border-white/10 hover:bg-white/10 transition-colors">
                    <strong class="font-semibold text-white">Beginner Workout</strong>
                    <p class="text-gray-400">Suggest a simple routine.</p>
                </button>
            </div>
        </div>

        <!-- Input Area -->
        <footer class="flex-shrink-0 p-3 border-t border-white/10">
            <div x-show="error" class="text-red-400 bg-red-900/30 p-2 rounded-lg mb-2 text-xs text-center" x-text="error" x-transition></div>
            <form @submit.prevent="sendMessage()" class="flex items-center gap-2">
                <div class="relative flex-1">
                    <input
                        type="text"
                        x-model="prompt"
                        class="w-full bg-white/5 border border-white/10 rounded-full py-3 pl-5 pr-12 text-white placeholder-gray-400 focus:ring-2 focus:ring-orange-500 focus:border-orange-500 transition-all duration-300"
                        placeholder="Ask Verso AI..."
                        :disabled="isLoading"
                        aria-label="Chat input"
                    >
                    <!-- Mic button can be added here if needed for mobile -->
                </div>
                <button
                        type="submit"
                        class="w-12 h-12 flex-shrink-0 rounded-full bg-gradient-to-br from-orange-500 to-red-600 text-white flex items-center justify-center transition-transform duration-200 ease-in-out hover:scale-110 disabled:opacity-50 disabled:scale-100"
                        :disabled="isLoading || !prompt.trim()"
                        aria-label="Send message"
                >
                    <span class="material-symbols-outlined text-2xl" x-show="!isLoading">arrow_upward</span>
                    <div x-show="isLoading" class="w-6 h-6 border-2 border-white/50 border-t-white rounded-full animate-spin"></div>
                </button>
            </form>
            <p class="text-center text-xs text-gray-500 mt-2">Member Exclusive • Powered by Google Gemini</p>
        </footer>
    </div>

    <!-- Floating Chat Button -->
    <button
        x-show="!isOpen"
        @click="isOpen = true; $nextTick(() => $refs.messages.scrollTop = $refs.messages.scrollHeight)"
        title="Chat with Verso AI"
        class="chatbot-button group relative"
        style="background: radial-gradient(circle, #ff4500, #000);"
        x-cloak>
        <span class="absolute top-0 right-0 -mt-1 -mr-1 flex h-4 w-4">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-4 w-4 bg-green-500 border-2 border-gray-900"></span>
        </span>
        <span class="material-symbols-outlined text-white text-3xl">fitness_center</span>
    </button>
</div>

<!-- Alpine.js logic for the chatbot -->
<script>
    // IMPORTANT: All JavaScript logic below is preserved exactly as it was.
    // Only the HTML structure and CSS classes above have been modified for the new design.
    function versoChatbot() {
        return {
            isOpen: false,
            isLoading: false,
            prompt: '',
            error: null,
            csrfToken: '<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>',
            history: [],
            copiedCode: null,

            init() {
                this.history = [
                    { role: 'model', text: 'Hello! I am the Verso AI Assistant. How can I help you today? You can ask me about gym schedules, workout plans, membership details, and more!' }
                ];

                // Listen for an event to open the chatbot and send a message
                window.addEventListener('open-chatbot-with-prompt', (event) => {
                    this.isOpen = true;
                    this.sendSuggestedPrompt(event.detail.prompt);
                });
            },

            async sendMessage() {
                if (!this.prompt.trim() || this.isLoading) return;

                this.isLoading = true;
                this.error = null;
                this.history.push({ role: 'user', text: this.prompt });

                const currentPrompt = this.prompt;
                this.prompt = '';
                this.scrollToBottom();

                try {
                    const response = await fetch('chat_bot_services/customerdash-chatbot/gemini-chatbot.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            prompt: currentPrompt,
                            history: this.history.slice(0, -1), // Send all history *except* the new prompt
                            csrf_token: this.csrfToken
                        })
                    });

                    if (!response.ok) {
                        const err = await response.json();
                        throw new Error(err.error || `Error: ${response.statusText}`);
                    }

                    const data = await response.json();

                    if (data.success) {
                        this.history.push({ role: 'model', text: data.text });
                    } else {
                        throw new Error(data.error || 'Unknown error');
                    }

                } catch (err) {
                    this.error = err.message;
                } finally {
                    this.isLoading = false;
                    this.scrollToBottom();
                }
            },

            scrollToBottom() {
                this.$nextTick(() => {
                    const el = this.$refs.messages;
                    if (el) {
                        el.scrollTop = el.scrollHeight;
                    }
                });
            },

            sendSuggestedPrompt(suggestion) {
                this.prompt = suggestion;
                this.sendMessage();
            },

            formatMessage(text) {
                // 1. Escape HTML to prevent XSS
                const escapedText = text.replace(/</g, '&lt;').replace(/>/g, '&gt;');

                // 2. Process Markdown for code blocks first
                const codeBlockRegex = /```(\w*)\n([\s\S]*?)```/g;
                let formattedText = escapedText.replace(codeBlockRegex, (match, lang, code) => {
                    // Store the raw code for copying, and get a unique key
                    const rawCode = code.replace(/&lt;/g, '<').replace(/&gt;/g, '>');
                    const codeId = `code-${Math.random().toString(36).substring(2, 9)}`;
                    this[codeId] = rawCode.trim(); // Attach raw code to the Alpine component instance

                    return `
                        <div class="code-block-wrapper relative bg-black/30 rounded-lg my-2 font-mono text-sm border border-white/10">
                            <div class="flex justify-between items-center px-3 py-1.5 bg-black/20 rounded-t-md">
                                <span class="text-gray-400 text-xs">${lang || 'code'}</span>
                                <button @click="copyToClipboard('${codeId}')"
                                        class="copy-button p-1 rounded-md hover:bg-white/20 text-gray-300 hover:text-white transition-colors">
                                    <span class="material-symbols-outlined text-base" x-show="copiedCode !== '${codeId}'">content_copy</span>
                                    <span class="material-symbols-outlined text-base text-green-400" x-show="copiedCode === '${codeId}'">check</span>
                                </button>
                            </div>
                            <pre class="p-3 overflow-x-auto custom-scrollbar-small"><code>${code.trim()}</code></pre>
                        </div>
                    `;
                });

                // Process custom buttons like button:Text
                const buttonRegex = /\[button:(.*?)\]\(action:(.*?)\)/g;
                formattedText = formattedText.replace(buttonRegex, (match, buttonText, actionName) => {
                    if (actionName === 'book_session') {
                        // This button will dispatch an event to the main Alpine component
                        return `<button @click="$dispatch('open-booking-modal'); isOpen = false" class="mt-2 w-full text-center orange-gradient-bg text-white font-semibold py-2.5 px-4 rounded-lg hover:opacity-90 transition-opacity">
                                    ${buttonText}
                                </button>`;
                    }
                    return ''; // Return empty for unknown actions
                });

                // 3. Process other markdown like bold and newlines
                return formattedText
                    .replace(/\*\*(.*?)\*\*/g, '<strong class="font-semibold">$1</strong>') // Bold
                    .replace(/\n/g, '<br>'); // Newlines
            },

            copyToClipboard(codeId) {
                const textToCopy = this[codeId];
                if (!textToCopy) return;

                navigator.clipboard.writeText(textToCopy).then(() => {
                    this.copiedCode = codeId;
                    setTimeout(() => {
                        this.copiedCode = null;
                    }, 2000); // Reset icon after 2 seconds
                }).catch(err => {
                    console.error('Failed to copy text: ', err);
                    this.error = 'Failed to copy to clipboard.';
                });
            }
        }
    }
</script>