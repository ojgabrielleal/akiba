<script>
    import { onDestroy, onMount, tick } from "svelte";
    import { fly } from "svelte/transition";
    import toast from "svelte-hot-french-toast";
    import { AuthGuard, CustomModal, LoadingSpinner, MaskIcon } from "@/lib/components/public";
    import { player, setVolume, toggleAudio } from "@/lib/stores";
    import { SongRequestForm } from "@/lib/widgets/public";
    import SongCoverLightbox from "./SongCoverLightbox.svelte";
    import SongTitleTooltip from "./SongTitleTooltip.svelte";
    import {
        listenForOAuthAction,
        OAuthAction,
    } from "@/lib/utils";
    import { resolvePlaceholderImage } from "@/lib/utils";

    export let onair = null;
    export let stream = null;
    export let pageUrl = null;
    export let oauth = {};

    let visible = true;
    let observer;
    let mounted = false;
    function openRequestModal() {
        if (air?.song_requests_blocked) {
            toast.error("Você está bloqueado de fazer pedidos", { id: "song-request-blocked" });
            return;
        }

        modalRef?.open();
    }

    let modalRef;
    let coverLightboxOpen = false;
    let stopListeningForOAuthAction = () => {};

    $: air = onair?.data?.[0] ?? {};
    $: currentSong = stream?.current_song ?? {};
    $: program = air?.program ?? {};
    $: host = air?.host ?? program?.host ?? {};
    $: canRender = Boolean(onair?.data?.[0]);
    $: hasActiveHost = air?.execution_mode === "live";
    $: requestActionVisible = $player.playing && hasActiveHost;
    $: canRequestSong = requestActionVisible && air?.allows_song_requests;

    const handleSongRequestAction = () => {
        if (canRequestSong) {
            openRequestModal();
            return;
        }

        if (requestActionVisible) {
            toast.error("Pedidos fechados. Fica na escuta!");
        }
    };

    const openCoverLightbox = () => {
        coverLightboxOpen = true;
    };

    const closeCoverLightbox = () => {
        coverLightboxOpen = false;
    };

    const observeMainPlayer = async () => {
        await tick();
        observer?.disconnect();

        const mainPlayer = document.querySelector("[data-main-player]");

        if (!mainPlayer) {
            visible = true;
            return;
        }

        observer = new IntersectionObserver(
            ([entry]) => {
                visible = !entry.isIntersecting;
            },
            { threshold: 0.15 },
        );

        observer.observe(mainPlayer);
    };

    $: if (mounted && pageUrl) {
        observeMainPlayer();
    }

    onMount(() => {
        mounted = true;
        observeMainPlayer();
        stopListeningForOAuthAction = listenForOAuthAction(
            OAuthAction.OPEN_SONG_REQUEST,
            () => openRequestModal(),
        );
    });

    onDestroy(() => {
        observer?.disconnect();
        stopListeningForOAuthAction();

        if (typeof window !== "undefined") {
            window.dispatchEvent(new CustomEvent("akiba:player-bar-visibility", {
                detail: { visible: false },
            }));
        }
    });

    $: if (mounted && typeof window !== "undefined") {
        window.dispatchEvent(new CustomEvent("akiba:player-bar-visibility", {
            detail: { visible: canRender && visible },
        }));
    }
</script>

{#if canRender && visible}
    <CustomModal bind:this={modalRef}>
        <div slot="content" let:close>
            {#if air?.allows_song_requests}
                <AuthGuard
                    title="Entre para pedir sua música"
                    description="Use sua conta para continuar."
                    action={OAuthAction.OPEN_SONG_REQUEST}
                variant="song-request"
                    containerClass="my-3 py-8 sm:py-10"
                    titleClass="text-suspense-aurora [[data-public-theme=light]_&]:text-blue-night"
                    descriptionClass="text-suspense-aurora/70 [[data-public-theme=light]_&]:text-blue-night/60"
                    {oauth}
                >
                    <SongRequestForm {close} {oauth} blocked={Boolean(air?.song_requests_blocked)} />
                </AuthGuard>
            {:else}
                <div class="px-2 py-4 text-center font-noto-sans">
                    <h2 class="text-xl font-extrabold text-blue-night">
                        Pedidos musicais fechados
                    </h2>
                    <p class="mt-2 text-sm text-gray-600">
                        A locução ainda não abriu os pedidos.
                    </p>
                </div>
            {/if}
        </div>
    </CustomModal>

    <SongCoverLightbox
        open={coverLightboxOpen}
        cover={currentSong.cover}
        music={currentSong.music}
        close={closeCoverLightbox}
    />

    <aside
        class="public-player-bar fixed inset-x-0 bottom-0 z-[180] border-t border-blue-skywave/20 bg-blue-night/95 backdrop-blur-md"
        transition:fly={{ y: 88, duration: 240 }}
    >
        {#if $player.playing && !$player.loading}
            <div
                class="player-wave pointer-events-none absolute inset-x-0 top-3 bottom-0 hidden items-end sm:flex"
                aria-hidden="true"
            >
                {#each $player.waveLevels as level, index}
                    <span
                        class="player-wave__bar"
                        style={`height: ${Math.round(5 + level * 42 + Math.abs(Math.sin(index * 0.34)) * level * 22)}%; opacity: ${0.22 + level * 0.36};`}
                    ></span>
                {/each}
            </div>
        {/if}

        <div class="container-page relative grid min-h-18 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-3 py-2 lg:grid-cols-[auto_minmax(0,1fr)_auto_auto_auto]">
            <button
                type="button"
                class="group/cover relative z-10 size-12 shrink-0 cursor-zoom-in overflow-hidden rounded-md bg-blue-ocean focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric"
                aria-label="Ver capa da música em tela cheia"
                on:click={openCoverLightbox}
            >
                <img
                    src={resolvePlaceholderImage(currentSong.cover, "placeholder")}
                    alt={currentSong.music ? `Capa da música ${currentSong.music}` : "Capa da música atual"}
                    class="h-full w-full object-cover transition duration-300 ease-out group-hover/cover:scale-[1.03] group-focus-visible/cover:scale-[1.03] motion-reduce:transform-none motion-reduce:transition-none"
                />
            </button>

            <div class="relative z-10 min-w-0 max-w-[min(42rem,52vw)] font-noto-sans uppercase italic">
                <p class="text-[0.65rem] font-black tracking-[0.12em] text-suspense-aurora/45">
                    Tocando agora
                </p>
                <SongTitleTooltip
                    music={currentSong.music}
                    titleClass="block truncate font-song-title text-sm font-black text-suspense-aurora sm:text-base"
                />
                <p class="truncate text-[0.7rem] font-bold text-suspense-aurora/50">
                    {program.name} {host.nickname ? `· ${host.nickname}` : ""}
                </p>
            </div>

            {#if hasActiveHost}
                <button
                    type="button"
                    aria-label="Faça o seu pedido"
                    class="relative z-10 hidden size-11 cursor-pointer items-center justify-center rounded-full bg-blue-skywave text-blue-night transition duration-200 ease-out hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-amber active:scale-95 motion-reduce:transform-none motion-reduce:transition-none lg:flex"
                    on:click={handleSongRequestAction}
                >
                    <MaskIcon icon="/svg/telegram.svg" class="size-5" />
                </button>
            {/if}

            <div class="group/volume relative z-10 hidden py-3 lg:block">
                <button
                    type="button"
                    aria-label={`Volume ${Math.round($player.volume * 100)}%`}
                    class={[
                        "flex size-11 cursor-pointer items-center justify-center rounded-full transition duration-200 ease-out hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-amber active:scale-95 motion-reduce:transform-none motion-reduce:transition-none",
                        { "bg-orange-amber": !$player.playing },
                        { "bg-blue-skywave": $player.playing },
                        { "cursor-wait": $player.loading },
                    ]}
                >
                    <img
                        src="/svg/volume.svg"
                        alt=""
                        aria-hidden="true"
                        class="size-5 brightness-0"
                    />
                </button>
                <div class="absolute top-1/2 right-full z-30 hidden w-44 -translate-y-1/2 pr-3 group-hover/volume:block group-focus-within/volume:block">
                    <div class="public-player-bar-volume rounded-md border border-blue-skywave/20 bg-blue-night px-3 py-2 shadow-lg shadow-blue-night/40">
                        <div class="mb-2 flex items-center justify-between font-noto-sans text-[0.65rem] font-black uppercase">
                            <span class="text-suspense-aurora/45">Volume</span>
                            <span class={[
                                { "text-orange-amber": !$player.playing },
                                { "text-blue-skywave": $player.playing },
                            ]}>{Math.round($player.volume * 100)}%</span>
                        </div>
                        <input
                            id="player-bar-volume"
                            name="player-bar-volume"
                            type="range"
                            min="0"
                            max="1"
                            step="0.01"
                            value={$player.volume}
                            class={[
                                "w-full cursor-pointer",
                                { "accent-orange-amber": !$player.playing },
                                { "accent-blue-skywave": $player.playing },
                            ]}
                            on:input={(event) => setVolume(event.currentTarget.value)}
                        />
                    </div>
                </div>
            </div>

            <div class="relative z-10">
                {#if !$player.playing && !$player.loading}
                    <button
                        type="button"
                        on:click={toggleAudio}
                        class="absolute -top-11 right-0 z-20 cursor-pointer whitespace-nowrap rounded-full bg-orange-citric px-3 py-1 font-noto-sans text-[0.65rem] font-black uppercase italic tracking-[0.06em] text-blue-night shadow-lg shadow-blue-night/40 transition duration-200 ease-out hover:-translate-y-0.5 hover:brightness-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric motion-reduce:transform-none motion-reduce:transition-none"
                    >
                        Clique para ouvir
                        <span
                            aria-hidden="true"
                            class="absolute -bottom-1 right-4 size-2 rotate-45 bg-orange-citric"
                        ></span>
                    </button>
                {/if}
                <button
                    type="button"
                    aria-label={$player.loading ? "Carregando rádio" : $player.playing ? "Pausar rádio" : "Tocar rádio"}
                    aria-busy={$player.loading}
                    disabled={$player.loading && !$player.playing}
                    class={[
                        "flex size-11 cursor-pointer items-center justify-center rounded-full transition duration-200 ease-out hover:scale-105 active:scale-95 motion-reduce:transform-none motion-reduce:transition-none",
                        { "bg-orange-amber": !$player.playing },
                        { "bg-blue-skywave": $player.playing },
                        { "cursor-wait": $player.loading },
                    ]}
                    on:click={toggleAudio}
                >
                    {#if $player.loading}
                        <LoadingSpinner size="sm" tone="dark" label="Carregando rádio" />
                    {:else}
                        <img
                            src={$player.playing ? "/svg/pause.svg" : "/svg/play.svg"}
                            alt=""
                            aria-hidden="true"
                            class="w-4"
                        />
                    {/if}
                </button>
            </div>
        </div>
    </aside>
{/if}

<style>
    .player-wave {
        gap: 1px;
    }

    .player-wave__bar {
        min-width: 1px;
        flex: 1;
        position: relative;
        background: rgba(39, 55, 82, 0.42);
        transform-origin: bottom;
        transition:
            height 62ms ease-out,
            opacity 62ms ease-out;
    }

    .player-wave__bar::after {
        content: "";
        position: absolute;
        inset-inline: 0;
        top: -0.35rem;
        height: 1px;
        background: rgba(86, 104, 132, 0.32);
    }

</style>
