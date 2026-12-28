<script>
    import { page } from "@inertiajs/svelte";
    import { fade } from "svelte/transition";
    import MaskIcon from "@/lib/components/public/media/MaskIcon.svelte";
    import { rememberOAuthAction, themeClass } from "@/lib/utils";

    export let oauth = null;
    export let title = "Entre para continuar";
    export let description = "Você precisa estar autenticado para acessar este conteúdo.";
    export let buttonLabel = null;
    export let providers = [
        {
            name: "google",
            label: "Entrar com Google",
            icon: "/svg/google.svg",
            iconClass: "",
            class: "bg-neutral-white text-blue-night shadow-[0_0.75rem_1.5rem_rgba(0,0,20,0.22)] hover:bg-orange-citric",
        },
        {
            name: "discord",
            label: "Entrar com Discord",
            icon: "/svg/discord.svg",
            class: "bg-[#5865f2] text-neutral-white shadow-[0_0.75rem_1.5rem_rgba(0,0,20,0.24)] hover:bg-orange-citric hover:text-blue-night",
        },
    ];
    export let containerClass = "";
    export let titleClass = "text-blue-night";
    export let descriptionClass = "text-blue-night/60";
    export let buttonClass = themeClass("text", "blue-night", { fixed: true });
    export let action = null;
    export let compact = false;
    export let reason = "default";
    export let redirectTo = null;
    export let variant = "default";

    let menuOpen = false;
    let menuEl;

    $: loginProviders = providers.length === 1 && buttonLabel
        ? [{ ...providers[0], label: buttonLabel }]
        : providers;
    $: currentUrl = $page.url ?? "/";
    $: authRedirect = redirectTo ?? currentUrl;
    $: resolvedOAuth = oauth ?? $page.props.oauth ?? {};
    $: recognizedPanelHref = `/panel/recognized-auth?redirect=${encodeURIComponent(authRedirect)}`;
    $: isInternalRecognized = Boolean(resolvedOAuth?.internal_browser_recognized);
    $: authHref = isInternalRecognized
        ? recognizedPanelHref
        : `/entrar?reason=${encodeURIComponent(reason)}&redirect=${encodeURIComponent(authRedirect)}`;
    $: isAuthenticated = Boolean(resolvedOAuth?.authenticated);
    $: isSongRequestVariant = variant === "song-request";

    const providerHref = (provider) =>
        `/oauth/${provider.name}/redirect?redirect=${encodeURIComponent(authRedirect)}`;

    const providerLabel = (provider) =>
        provider.name === "google" ? "Google" : provider.name === "discord" ? "Discord" : provider.label;

    const closeMenu = () => {
        menuOpen = false;
    };

    const toggleMenu = () => {
        const next = !menuOpen;
        if (next) {
            window.dispatchEvent(new CustomEvent("akiba:login-menu:open", { detail: { source: menuEl } }));
        }
        menuOpen = next;
    };

    const handleOtherMenuOpen = (event) => {
        if (menuOpen && event.detail?.source !== menuEl) {
            closeMenu();
        }
    };

    const handleOutsideClick = (event) => {
        if (menuOpen && menuEl && !menuEl.contains(event.target)) {
            closeMenu();
        }
    };

    const handleKeydown = (event) => {
        if (menuOpen && event.key === "Escape") {
            closeMenu();
        }
    };

    const authenticate = () => {
        closeMenu();
        rememberOAuthAction(action);
    };

</script>

<svelte:window on:click={handleOutsideClick} on:keydown={handleKeydown} on:akiba:login-menu:open={handleOtherMenuOpen} />

{#if isAuthenticated}
    <slot />
{:else}
    <div class={[
        "flex flex-col items-center text-center font-noto-sans",
        compact ? "" : isSongRequestVariant ? "px-4 py-5 sm:px-6 sm:py-6" : "px-5 py-6",
        isSongRequestVariant && "mx-auto w-full max-w-sm",
        containerClass,
    ]}>
        {#if !compact}
            {#if isSongRequestVariant}
                <div class="mb-3 flex items-center justify-center gap-2 text-[0.62rem] font-black uppercase tracking-[0.22em] text-blue-skywave">
                    <span class="h-px w-10 bg-linear-to-r from-transparent to-blue-skywave/80" aria-hidden="true"></span>
                    Pedido musical
                    <span class="h-px w-10 bg-linear-to-l from-transparent to-blue-skywave/80" aria-hidden="true"></span>
                </div>
            {/if}
            <span class={[
                "flex items-center justify-center text-orange-citric",
                isSongRequestVariant ? "mb-4 gap-2.5" : "mb-3 gap-2",
            ]}>
                <span class={[
                    "h-px bg-orange-citric/70",
                    isSongRequestVariant ? "w-12" : "w-8",
                ]} aria-hidden="true"></span>
                {#if isSongRequestVariant}
                    <span class="flex items-center gap-1.5" aria-hidden="true">
                        <span class="h-5 w-1 rounded-full bg-blue-skywave/70"></span>
                        <img
                            src="/svg/akiba.svg"
                            alt=""
                            class="size-8 filter-orange-citric"
                            width="32"
                            height="32"
                        />
                        <span class="h-5 w-1 rounded-full bg-blue-skywave/70"></span>
                    </span>
                {:else}
                    <img
                        src="/svg/akiba.svg"
                        alt=""
                        aria-hidden="true"
                        class="size-8 filter-orange-citric"
                        width="32"
                        height="32"
                    />
                {/if}
                <span class={[
                    "h-px bg-orange-citric/70",
                    isSongRequestVariant ? "w-12" : "w-8",
                ]} aria-hidden="true"></span>
            </span>
            <p class={[
                isSongRequestVariant ? "text-[0.92rem] tracking-wide" : "text-sm",
                "font-black uppercase italic",
                titleClass,
                themeClass("text", "blue-night", { theme: "light" }),
            ]}>
                {title}
            </p>
            <p class={[
                "mt-1.5 max-w-72 leading-snug",
                isSongRequestVariant ? "text-[0.84rem] font-semibold" : "text-sm",
                descriptionClass,
                themeClass("text", "blue-night/70", { theme: "light" }),
            ]}>
                {description}
            </p>
            {#if isSongRequestVariant}
                <p class="mt-3 text-[0.65rem] font-black uppercase tracking-[0.16em] text-orange-citric/90">
                    Volte ao pedido depois de entrar
                </p>
            {/if}
        {/if}

        {#if compact}
            {#if isInternalRecognized}
                <a
                    href={authHref}
                    class={[
                        "flex min-h-9 cursor-pointer items-center gap-2 rounded-full bg-orange-citric px-4 py-2 text-sm font-extrabold uppercase italic transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none",
                        buttonClass,
                        "!text-white",
                    ]}
                    on:click={authenticate}
                >
                    <MaskIcon
                        icon="/svg/profile.svg"
                        class="size-5 !bg-white"
                    />
                    {buttonLabel ?? "Entrar"}
                </a>
            {:else}
                <div bind:this={menuEl} class="relative inline-flex">
                    <button
                        type="button"
                        aria-expanded={menuOpen}
                        aria-haspopup="menu"
                        class={[
                            "flex min-h-9 cursor-pointer items-center gap-2 rounded-full bg-orange-citric px-4 py-2 text-sm font-extrabold uppercase italic transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none",
                            buttonClass,
                            "!text-white",
                        ]}
                        on:click|stopPropagation={toggleMenu}
                    >
                        <MaskIcon
                            icon="/svg/profile.svg"
                            class="size-5 !bg-white"
                        />
                        {buttonLabel ?? "Entrar"}
                    </button>
                    {#if menuOpen}
                        <div
                            role="menu"
                            transition:fade={{ duration: 120 }}
                            class="absolute right-0 top-full z-[150] mt-2.5 min-w-44 rounded-xl border border-white/15 bg-blue-night p-1.5 text-left shadow-[0_14px_32px_rgba(0,0,0,0.45)]"
                        >
                            <span aria-hidden="true" class="absolute -top-1.5 right-6 size-3 rotate-45 border-l border-t border-white/15 bg-blue-night"></span>
                            <p class="px-2.5 pb-1.5 pt-1 text-[10px] font-extrabold uppercase tracking-wider text-suspense-aurora/50">
                                Entrar com
                            </p>
                            {#each loginProviders as provider}
                                <a
                                    href={providerHref(provider)}
                                    role="menuitem"
                                    on:click={authenticate}
                                    class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-bold text-suspense-aurora/85 transition hover:bg-orange-citric hover:text-blue-night"
                                >
                                    <MaskIcon icon={provider.icon} class="size-4 shrink-0" />
                                    <span>{providerLabel(provider)}</span>
                                </a>
                            {/each}
                        </div>
                    {/if}
                </div>
            {/if}
        {:else if isInternalRecognized}
            <a
                href={authHref}
                class={[
                    isSongRequestVariant
                        ? "mt-5 flex min-h-11 w-full max-w-72 items-center justify-center gap-2.5 rounded-full bg-orange-citric px-6 py-2.5 text-center font-noto-sans text-sm font-black uppercase italic shadow-[0_0.9rem_1.6rem_rgba(255,170,53,0.2)] transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none"
                        : "mt-5 flex min-h-11 w-full max-w-xs items-center justify-center gap-3 rounded-full bg-orange-citric px-5 py-2.5 text-center font-noto-sans text-sm font-extrabold uppercase italic transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none",
                    themeClass("text", "blue-night", { fixed: true }),
                    "!text-white",
                ]}
                on:click={authenticate}
            >
                <MaskIcon icon="/svg/profile.svg" class="size-5 shrink-0 !bg-white" />
                Entrar
            </a>
        {:else}
            <div bind:this={menuEl} class={["relative mt-5 w-full", isSongRequestVariant ? "max-w-72" : "max-w-xs"]}>
                <button
                    type="button"
                    aria-expanded={menuOpen}
                    aria-haspopup="menu"
                    class={[
                        isSongRequestVariant
                            ? "flex min-h-11 w-full cursor-pointer items-center justify-center gap-2.5 rounded-full bg-orange-citric px-6 py-2.5 text-center font-noto-sans text-sm font-black uppercase italic shadow-[0_0.9rem_1.6rem_rgba(255,170,53,0.2)] transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none"
                            : "flex min-h-11 w-full cursor-pointer items-center justify-center gap-3 rounded-full bg-orange-citric px-5 py-2.5 text-center font-noto-sans text-sm font-extrabold uppercase italic transition duration-300 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric active:translate-y-0 motion-reduce:transform-none motion-reduce:transition-none",
                        themeClass("text", "blue-night", { fixed: true }),
                        "!text-white",
                    ]}
                    on:click|stopPropagation={toggleMenu}
                >
                    <MaskIcon icon="/svg/profile.svg" class="size-5 shrink-0 !bg-white" />
                    {buttonLabel ?? "Entrar"}
                </button>
                {#if menuOpen}
                    <div
                        role="menu"
                        transition:fade={{ duration: 120 }}
                        class="absolute left-1/2 top-full z-[150] mt-2.5 min-w-44 -translate-x-1/2 rounded-xl border border-white/15 bg-blue-night p-1.5 text-left shadow-[0_14px_32px_rgba(0,0,0,0.45)]"
                    >
                        <span aria-hidden="true" class="absolute -top-1.5 left-1/2 size-3 -translate-x-1/2 rotate-45 border-l border-t border-white/15 bg-blue-night"></span>
                        <p class="px-2.5 pb-1.5 pt-1 text-[10px] font-extrabold uppercase tracking-wider text-suspense-aurora/50">
                            Entrar com
                        </p>
                        {#each loginProviders as provider}
                            <a
                                href={providerHref(provider)}
                                role="menuitem"
                                on:click={authenticate}
                                class="flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-bold text-suspense-aurora/85 transition hover:bg-orange-citric hover:text-blue-night"
                            >
                                <MaskIcon icon={provider.icon} class="size-4 shrink-0" />
                                <span>{providerLabel(provider)}</span>
                            </a>
                        {/each}
                    </div>
                {/if}
            </div>
        {/if}
    </div>
{/if}
