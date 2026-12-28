<script>
    import { onDestroy, onMount, tick } from "svelte";
    import { Link, page } from "@inertiajs/svelte";
    import { fly } from "svelte/transition";
    import axios from "axios";
    import { publicAnimations } from "@/lib/constants";

    export let oauth = {};

    const OPEN_KEY = "akiba:chat:open";
    const WELCOME_KEY = "akiba:chat:welcome_dismissed";
    const POLL_INTERVAL_MS = 10000;

    let open = false;
    let playerBarVisible = false;
    let activeTab = "chat";
    let welcomeDismissed = false;
    let messages = [];
    let onlineUsers = [];
    let viewerRole = "";
    let lastId = 0;
    let draft = "";
    let loading = false;
    let sending = false;
    let quoting = null;
    let errorMessage = "";
    let listEl;
    let inputEl;
    let pollTimer = null;

    $: authenticated = Boolean(oauth?.authenticated);
    $: isModerator = Boolean(oauth?.is_member);
    $: profile = oauth?.profile;
    $: myName = profile?.nickname || profile?.username || "Você";
    $: myAvatar = profile?.avatar || "/img/placeholders/avatar.webp";
    $: loginRedirect = `/entrar?reason=default&redirect=${encodeURIComponent($page.url ?? "/")}`;
    $: groupedMessages = buildGroupedMessages(messages);
    $: activeUsers = onlineUsers;

    const formatDayLabel = (day) => {
        if (!day) return "";
        const now = new Date();
        const today = now.toISOString().slice(0, 10);
        const yesterdayDate = new Date(now);
        yesterdayDate.setDate(now.getDate() - 1);
        const yesterday = yesterdayDate.toISOString().slice(0, 10);

        if (day === today) return "Hoje";
        if (day === yesterday) return "Ontem";

        const [year, month, date] = day.split("-");
        return `${date}/${month}/${year}`;
    };

    const buildGroupedMessages = (items) => {
        let lastDay = null;
        return items.map((item) => {
            const showDay = item.day && item.day !== lastDay;
            lastDay = item.day;
            return { ...item, showDay, dayLabel: showDay ? formatDayLabel(item.day) : "" };
        });
    };

    const scrollToBottom = async () => {
        await tick();
        if (listEl) {
            listEl.scrollTop = listEl.scrollHeight;
        }
    };

    const isNearBottom = () => {
        if (!listEl) return true;
        return listEl.scrollHeight - listEl.scrollTop - listEl.clientHeight < 120;
    };

    const fetchMessages = async (initial = false) => {
        if (!open) return;
        if (initial) loading = true;

        try {
            const shouldStick = initial || isNearBottom();
            const { data } = await axios.get("/chat/messages", {
                params: initial ? {} : { after_id: lastId },
            });

            const incoming = Array.isArray(data?.messages) ? data.messages : [];
            if (Array.isArray(data?.online_users)) {
                onlineUsers = data.online_users;
            }
            if (data?.viewer_role) {
                viewerRole = data.viewer_role;
            }

            if (initial) {
                messages = incoming;
                lastId = data?.last_id ?? 0;
                await scrollToBottom();
            } else if (incoming.length > 0) {
                const existingIds = new Set(messages.map((item) => item.id));
                const fresh = incoming.filter((item) => !existingIds.has(item.id));
                if (fresh.length > 0) {
                    messages = [...messages, ...fresh].slice(-120);
                    lastId = Math.max(lastId, ...fresh.map((item) => item.id));
                    if (shouldStick && activeTab === "chat") {
                        await scrollToBottom();
                    }
                }
            }
        } catch {
            // Silently ignore transient polling errors
        } finally {
            if (initial) loading = false;
        }
    };

    const startPolling = () => {
        stopPolling();
        if (!open || typeof document === "undefined" || document.visibilityState !== "visible") return;
        pollTimer = window.setInterval(() => {
            fetchMessages(false);
        }, POLL_INTERVAL_MS);
    };

    const stopPolling = () => {
        if (pollTimer) {
            window.clearInterval(pollTimer);
            pollTimer = null;
        }
    };

    const setOpen = (value) => {
        open = value;
        try {
            localStorage.setItem(OPEN_KEY, value ? "1" : "0");
        } catch {}

        window.dispatchEvent(new CustomEvent("akiba:chat:state", { detail: { open: value } }));

        if (value) {
            fetchMessages(messages.length === 0);
            startPolling();
        } else {
            stopPolling();
        }
    };

    const dismissWelcome = () => {
        welcomeDismissed = true;
        try {
            localStorage.setItem(WELCOME_KEY, "1");
        } catch {}
    };

    const submitMessage = async () => {
        const text = draft.trim();
        if (!text || sending || !authenticated) return;

        sending = true;
        errorMessage = "";

        const payloadMessage = quoting
            ? `> @${quoting.name}: ${quoting.snippet}\n${text}`
            : text;

        try {
            const { data } = await axios.post("/chat/messages", { message: payloadMessage.slice(0, 500) });
            if (data?.message) {
                const exists = messages.some((item) => item.id === data.message.id);
                if (!exists) {
                    messages = [...messages, data.message].slice(-120);
                }
                lastId = Math.max(lastId, data.message.id);
                draft = "";
                quoting = null;
                activeTab = "chat";
                await scrollToBottom();
            }
        } catch (error) {
            errorMessage =
                error?.response?.data?.message ||
                "Não foi possível enviar sua mensagem.";
        } finally {
            sending = false;
            await tick();
            autoResizeInput();
            inputEl?.focus();
        }
    };

    const parseQuote = (raw) => {
        if (typeof raw !== "string" || !raw.startsWith("> ")) {
            return { quote: null, body: raw };
        }
        const newlineIndex = raw.indexOf("\n");
        if (newlineIndex === -1) {
            return { quote: null, body: raw };
        }
        return {
            quote: raw.slice(2, newlineIndex),
            body: raw.slice(newlineIndex + 1),
        };
    };

    const quoteMessage = async (item) => {
        if (!authenticated || !item?.author?.name) return;
        const { body } = parseQuote(item.message ?? "");
        const cleanBody = body.replace(/\s+/g, " ").trim();
        const snippet = cleanBody.length > 80 ? `${cleanBody.slice(0, 77)}...` : cleanBody;
        quoting = {
            name: item.author.name,
            snippet,
        };
        activeTab = "chat";
        await tick();
        inputEl?.focus();
    };

    const mentionUser = async (name) => {
        if (!authenticated || !name) return;
        const mention = `@${name} `;
        if (!draft.includes(mention)) {
            draft = draft ? `${draft.trimEnd()} ${mention}` : mention;
        }
        activeTab = "chat";
        await tick();
        inputEl?.focus();
    };

    const removeMessage = async (uuid) => {
        try {
            await axios.delete(`/chat/messages/${uuid}`);
            messages = messages.filter((item) => item.uuid !== uuid);
        } catch {
            errorMessage = "Não foi possível remover a mensagem.";
        }
    };

    const clearChat = async () => {
        if (!isModerator) return;
        if (!window.confirm("Limpar todas as mensagens do chat?")) return;

        try {
            await axios.post("/chat/clear");
            messages = [];
            lastId = 0;
        } catch {
            errorMessage = "Não foi possível limpar o chat.";
        }
    };

    const toggleMuteUser = async (user) => {
        if (!isModerator || !user?.key) return;
        const action = user.is_muted ? "unmute" : "mute";
        errorMessage = "";

        try {
            const { data } = await axios.post("/chat/moderation/mute", {
                member_key: user.key,
                action,
            });
            if (Array.isArray(data?.online_users)) {
                onlineUsers = data.online_users;
            }
        } catch (error) {
            errorMessage =
                error?.response?.data?.message ||
                "Não foi possível atualizar o silenciamento.";
        }
    };

    const toggleBanUser = async (user) => {
        if (!isModerator || !user?.key) return;
        const action = user.is_banned ? "unban" : "ban";
        if (action === "ban" && !window.confirm(`Banir ${user.name} do chat?`)) return;
        errorMessage = "";

        try {
            const { data } = await axios.post("/chat/moderation/ban", {
                member_key: user.key,
                action,
            });
            if (Array.isArray(data?.online_users)) {
                onlineUsers = data.online_users;
            }
        } catch (error) {
            errorMessage =
                error?.response?.data?.message ||
                "Não foi possível atualizar o banimento.";
        }
    };

    const autoResizeInput = () => {
        if (!inputEl) return;
        inputEl.style.height = "auto";
        inputEl.style.height = `${Math.min(inputEl.scrollHeight, 112)}px`;
    };

    const handleKeydown = (event) => {
        if (event.key === "Enter" && !event.shiftKey) {
            event.preventDefault();
            submitMessage();
        }
    };

    onMount(() => {
        try {
            welcomeDismissed = localStorage.getItem(WELCOME_KEY) === "1";
            if (authenticated && localStorage.getItem(OPEN_KEY) === "1") {
                open = true;
                window.dispatchEvent(new CustomEvent("akiba:chat:state", { detail: { open: true } }));
                fetchMessages(true);
                startPolling();
            }
        } catch {}

        const handleVisibility = () => {
            if (document.visibilityState === "visible" && open) {
                fetchMessages(false);
                startPolling();
            } else {
                stopPolling();
            }
        };

        const handleToggleEvent = () => {
            setOpen(!open);
        };

        const handlePlayerBarVisibility = (event) => {
            playerBarVisible = Boolean(event.detail?.visible);
        };

        document.addEventListener("visibilitychange", handleVisibility);
        window.addEventListener("akiba:chat:toggle", handleToggleEvent);
        window.addEventListener("akiba:player-bar-visibility", handlePlayerBarVisibility);

        return () => {
            stopPolling();
            document.removeEventListener("visibilitychange", handleVisibility);
            window.removeEventListener("akiba:chat:toggle", handleToggleEvent);
            window.removeEventListener("akiba:player-bar-visibility", handlePlayerBarVisibility);
        };
    });

    onDestroy(() => {
        stopPolling();
    });
</script>

{#if open}
    <aside
        transition:fly={{ x: 340, duration: 220 }}
        aria-label="Chat integrado"
        class={[
            "fixed top-0 right-0 z-[200] flex w-full flex-col border-l border-white/10 bg-blue-night text-suspense-aurora shadow-[-14px_0_40px_rgba(0,0,0,0.5)] transition-[bottom] duration-300 ease-out motion-reduce:transition-none sm:w-96 lg:w-[400px]",
            playerBarVisible ? "bottom-0 sm:bottom-[5.25rem]" : "bottom-0",
        ]}
    >
        <!-- Header com abas estilo Blast -->
        <header class="flex h-14 shrink-0 items-center justify-between border-b border-white/10 bg-blue-marinho/95 px-2.5">
            <div class="flex h-full items-center gap-1" role="tablist" aria-label="Abas do chat">
                <button
                    type="button"
                    role="tab"
                    aria-selected={activeTab === "chat"}
                    on:click={() => { activeTab = "chat"; scrollToBottom(); }}
                    class={[
                        "relative flex h-full cursor-pointer items-center px-3.5 font-noto-sans text-xs font-extrabold uppercase tracking-wide transition",
                        activeTab === "chat"
                            ? "text-suspense-aurora"
                            : "text-suspense-aurora/50 hover:text-suspense-aurora/85",
                    ]}
                >
                    Chat
                    {#if activeTab === "chat"}
                        <span class="absolute inset-x-0 bottom-0 h-0.5 bg-orange-citric" aria-hidden="true"></span>
                    {/if}
                </button>

                <button
                    type="button"
                    role="tab"
                    aria-selected={activeTab === "users"}
                    on:click={() => (activeTab = "users")}
                    class={[
                        "relative flex h-full cursor-pointer items-center gap-1.5 px-3.5 font-noto-sans text-xs font-extrabold uppercase tracking-wide transition",
                        activeTab === "users"
                            ? "text-suspense-aurora"
                            : "text-suspense-aurora/50 hover:text-suspense-aurora/85",
                    ]}
                >
                    <span>Online</span>
                    <span class="inline-flex h-[1.125rem] min-w-[1.125rem] items-center justify-center rounded-full bg-orange-morning/20 px-1 text-[10px] font-black text-orange-morning">
                        {activeUsers.length}
                    </span>
                    {#if activeTab === "users"}
                        <span class="absolute inset-x-0 bottom-0 h-0.5 bg-orange-citric" aria-hidden="true"></span>
                    {/if}
                </button>
            </div>

            <button
                type="button"
                on:click={() => setOpen(false)}
                aria-label="Fechar chat"
                class={`inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg text-suspense-aurora/70 hover:bg-orange-citric hover:text-blue-night ${publicAnimations.iconButtonInteractive}`}
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18" />
                    <path d="m6 6 12 12" />
                </svg>
            </button>
        </header>

        {#if activeTab === "chat"}
            <!-- Lista compacta de mensagens estilo Blast -->
            <div bind:this={listEl} class="chat-scroll flex-1 overflow-y-auto py-2 text-[13px] leading-snug">
                {#if loading}
                    <p class="px-4 py-8 text-center text-xs font-semibold text-suspense-aurora/55">
                        Carregando mensagens...
                    </p>
                {:else if groupedMessages.length === 0}
                    <p class="px-4 py-8 text-center text-xs font-semibold text-suspense-aurora/55">
                        Nenhuma mensagem ainda. Seja o primeiro a dar um oi!
                    </p>
                {:else}
                    {#each groupedMessages as item (item.uuid)}
                        {#if item.showDay}
                            <div class="my-2 flex items-center gap-2 px-3">
                                <span class="h-px flex-1 bg-white/10"></span>
                                <span class="text-[10px] font-bold uppercase tracking-widest text-suspense-aurora/45">
                                    {item.dayLabel}
                                </span>
                                <span class="h-px flex-1 bg-white/10"></span>
                            </div>
                        {/if}

                        <div
                            class={[
                                "group relative flex items-center gap-2 px-3 py-1.5 transition-colors",
                                item.author?.is_internal
                                    ? "border-l-2 border-orange-morning hover:bg-white/[0.04]"
                                    : "hover:bg-white/[0.04]",
                            ]}
                        >
                            <span class="shrink-0 font-mono text-[10px] leading-none tabular-nums text-suspense-aurora/45">
                                {item.time}
                            </span>

                            <div class="min-w-0 flex-1 break-words leading-snug">
                                {#if parseQuote(item.message).quote}
                                    <p class="mb-0.5 truncate border-l-2 border-white/25 pl-2 text-[11px] text-suspense-aurora/55">
                                        {parseQuote(item.message).quote}
                                    </p>
                                {/if}
                                {#if item.author?.is_internal}
                                    <span class="mr-1 inline-flex items-center gap-1 font-extrabold text-orange-morning">
                                        {item.author?.name}
                                    </span>
                                {:else}
                                    <span class="mr-1 font-bold text-suspense-aurora/75">
                                        {item.author?.name}
                                    </span>
                                {/if}
                                <span class="text-suspense-aurora/95">{parseQuote(item.message).body}</span>
                            </div>

                            <div class="pointer-events-none absolute right-2 top-1/2 flex -translate-y-1/2 shrink-0 items-center gap-0.5 rounded-lg bg-blue-night/95 px-1 py-0.5 opacity-0 shadow-md transition group-hover:pointer-events-auto group-hover:opacity-100 focus-within:pointer-events-auto focus-within:opacity-100">
                                {#if authenticated && item.author?.name}
                                    <button
                                        type="button"
                                        on:click={() => quoteMessage(item)}
                                        aria-label={`Responder ${item.author?.name}`}
                                        title={`Responder ${item.author?.name}`}
                                        class={`inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded text-suspense-aurora/55 hover:bg-orange-citric hover:text-blue-night ${publicAnimations.iconButtonInteractive}`}
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="9 17 4 12 9 7" />
                                            <path d="M20 18v-2a4 4 0 0 0-4-4H4" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        on:click={() => mentionUser(item.author?.name)}
                                        aria-label={`Mencionar ${item.author?.name}`}
                                        title={`Mencionar ${item.author?.name}`}
                                        class={`inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded text-suspense-aurora/55 hover:bg-orange-citric hover:text-blue-night ${publicAnimations.iconButtonInteractive}`}
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <circle cx="12" cy="12" r="4" />
                                            <path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8" />
                                        </svg>
                                    </button>
                                {/if}
                                {#if item.can_delete}
                                    <button
                                        type="button"
                                        on:click={() => removeMessage(item.uuid)}
                                        aria-label="Remover mensagem"
                                        title="Remover mensagem"
                                        class={`inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded text-suspense-aurora/45 hover:bg-orange-citric hover:text-blue-night ${publicAnimations.iconButtonInteractive}`}
                                    >
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M3 6h18" />
                                            <path d="M8 6V4h8v2" />
                                            <path d="m19 6-1 14H6L5 6" />
                                        </svg>
                                    </button>
                                {/if}
                            </div>
                        </div>
                    {/each}
                {/if}
            </div>

            {#if !welcomeDismissed}
                <div class="mx-2.5 mb-2 rounded-lg border border-orange-morning/30 bg-blue-marinho/95 p-3 text-xs leading-snug">
                    <div class="flex items-start justify-between gap-2">
                        <p class="font-bold text-orange-morning">Bem-vindo ao chat da Akiba!</p>
                        <button
                            type="button"
                            on:click={dismissWelcome}
                            aria-label="Fechar aviso"
                            class="cursor-pointer rounded p-0.5 text-suspense-aurora/55 hover:bg-orange-citric hover:text-blue-night"
                        >
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                <path d="M18 6 6 18" />
                                <path d="m6 6 12 12" />
                            </svg>
                        </button>
                    </div>
                    <p class="mt-1 text-suspense-aurora/75">
                        Espaço para interação entre ouvintes, locutores e equipe. Seja gentil e respeite todos!
                    </p>
                </div>
            {/if}
        {:else}
            <!-- Aba USUÁRIOS -->
            <div class="chat-scroll flex-1 overflow-y-auto p-3">
                {#if activeUsers.length === 0}
                    <p class="py-8 text-center text-xs font-semibold text-suspense-aurora/55">
                        Nenhum usuário recente ainda.
                    </p>
                {:else}
                    <ul class="space-y-1.5">
                        {#each activeUsers as user (user.key || user.name)}
                            <li class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 hover:bg-white/5">
                                <img
                                    src={user.avatar || "/img/placeholders/avatar.webp"}
                                    alt={user.name}
                                    class="h-10 w-10 shrink-0 rounded-full border border-white/15 object-cover object-top"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class={["truncate text-xs font-bold", user.is_internal ? "text-orange-morning" : "text-suspense-aurora"]}>
                                        {user.name}
                                    </p>
                                    <p class="text-[10px] font-semibold uppercase tracking-wide text-suspense-aurora/45">
                                        {user.role || (user.is_internal ? "Equipe Akiba" : "Ouvinte")}
                                        {#if user.is_banned}
                                            <span class="ml-1 text-orange-amber">· Banido</span>
                                        {:else if user.is_muted}
                                            <span class="ml-1 text-orange-amber">· Silenciado</span>
                                        {/if}
                                    </p>
                                </div>
                                {#if isModerator}
                                    <div class="flex shrink-0 items-center gap-0.5">
                                        <button
                                            type="button"
                                            on:click={() => mentionUser(user.name)}
                                            aria-label={`Mencionar ${user.name}`}
                                            title={`Mencionar ${user.name}`}
                                            class={`inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded text-suspense-aurora/55 hover:bg-orange-citric hover:text-blue-night ${publicAnimations.iconButtonInteractive}`}
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <circle cx="12" cy="12" r="4" />
                                                <path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            on:click={() => toggleMuteUser(user)}
                                            disabled={!user.key}
                                            aria-label={user.is_muted ? `Remover silêncio de ${user.name}` : `Silenciar ${user.name}`}
                                            title={user.is_muted ? `Remover silêncio de ${user.name}` : `Silenciar ${user.name} (15 min)`}
                                            class={[
                                                `inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded hover:bg-orange-citric hover:text-blue-night disabled:cursor-not-allowed disabled:opacity-40 ${publicAnimations.iconButtonInteractive}`,
                                                user.is_muted ? "bg-orange-citric/20 text-orange-citric" : "text-orange-morning/75",
                                            ]}
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M11 5 6 9H2v6h4l5 4V5Z" />
                                                <line x1="22" x2="16" y1="9" y2="15" />
                                                <line x1="16" x2="22" y1="9" y2="15" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            on:click={() => toggleBanUser(user)}
                                            disabled={!user.key}
                                            aria-label={user.is_banned ? `Desbanir ${user.name}` : `Banir ${user.name}`}
                                            title={user.is_banned ? `Desbanir ${user.name}` : `Banir ${user.name}`}
                                            class={[
                                                `inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded hover:bg-orange-citric hover:text-blue-night disabled:cursor-not-allowed disabled:opacity-40 ${publicAnimations.iconButtonInteractive}`,
                                                user.is_banned ? "bg-orange-citric/20 text-orange-citric" : "text-orange-morning/75",
                                            ]}
                                        >
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <circle cx="12" cy="12" r="10" />
                                                <path d="m4.9 4.9 14.2 14.2" />
                                            </svg>
                                        </button>
                                    </div>
                                {:else}
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-orange-amber" aria-hidden="true"></span>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                {/if}
            </div>
        {/if}

        <!-- Rodapé estilo Blast -->
        <footer class="shrink-0 border-t border-white/10 bg-blue-marinho/95 px-4 pt-4 pb-7">
            {#if authenticated}
                {#if quoting}
                    <div class="mb-2.5 flex items-center justify-between gap-2 rounded-lg border-l-2 border-orange-morning bg-blue-night/80 px-2.5 py-1.5 text-[11px]">
                        <p class="min-w-0 truncate text-suspense-aurora/75">
                            <span class="font-bold text-orange-morning">@{quoting.name}:</span>
                            {quoting.snippet}
                        </p>
                        <button
                            type="button"
                            on:click={() => (quoting = null)}
                            aria-label="Cancelar resposta"
                            class="shrink-0 cursor-pointer rounded p-0.5 text-suspense-aurora/55 hover:bg-orange-citric hover:text-blue-night"
                        >
                            <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                                <path d="M18 6 6 18" />
                                <path d="m6 6 12 12" />
                            </svg>
                        </button>
                    </div>
                {/if}
                <form on:submit|preventDefault={submitMessage} class="flex items-center gap-2.5">
                    <textarea
                        bind:this={inputEl}
                        bind:value={draft}
                        rows="1"
                        on:input={autoResizeInput}
                        on:keydown={handleKeydown}
                        maxlength="500"
                        placeholder="Digite sua mensagem..."
                        disabled={sending}
                        class="max-h-28 min-w-0 flex-1 resize-none overflow-y-auto rounded-2xl border border-white/15 bg-blue-night px-4 py-2.5 text-sm leading-snug text-suspense-aurora placeholder:text-suspense-aurora/45 focus:border-orange-citric focus:outline-none"
                    ></textarea>
                    <button
                        type="submit"
                        disabled={sending || !draft.trim()}
                        aria-label="Enviar mensagem"
                        class={`inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full bg-orange-citric text-blue-night disabled:cursor-not-allowed disabled:opacity-45 ${publicAnimations.iconButtonInteractive}`}
                    >
                        <svg class="h-4.5 w-4.5 -translate-x-[1px] translate-y-[1px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m22 2-7 20-4-9-9-4Z" />
                            <path d="M22 2 11 13" />
                        </svg>
                    </button>
                </form>
            {:else}
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-suspense-aurora/70">
                        Entre com sua conta para conversar.
                    </p>
                    <Link
                        href={loginRedirect}
                        class={`inline-flex shrink-0 items-center rounded-full bg-orange-citric px-4 py-1.5 text-xs font-black uppercase italic text-blue-night ${publicAnimations.buttonInteractive}`}
                    >
                        Entrar
                    </Link>
                </div>
            {/if}

            {#if errorMessage}
                <p class="mt-2 text-xs font-semibold text-orange-morning">{errorMessage}</p>
            {/if}

            <p class="mt-3 rounded-lg border border-orange-morning/40 bg-orange-morning/10 px-3 py-2 text-left text-xs font-semibold leading-relaxed text-orange-morning">
                <strong class="block uppercase tracking-wider">ATENÇÃO:</strong>
                Chat em fase de protótipo e testes. Por favor, não divulgue.
            </p>
        </footer>
    </aside>
{/if}

<style>
    .chat-scroll {
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.16) transparent;
    }

    .chat-scroll::-webkit-scrollbar {
        width: 5px;
    }

    .chat-scroll::-webkit-scrollbar-track {
        background: transparent;
    }

    .chat-scroll::-webkit-scrollbar-thumb {
        border-radius: 9999px;
        background-color: rgba(255, 255, 255, 0.16);
    }

    .chat-scroll::-webkit-scrollbar-thumb:hover {
        background-color: rgba(255, 255, 255, 0.28);
    }
</style>
