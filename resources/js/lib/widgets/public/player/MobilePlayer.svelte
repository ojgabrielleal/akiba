<script>
    import { onMount } from "svelte";
    import toast from "svelte-hot-french-toast";
    import { AuthGuard, CustomModal, LoadingSpinner } from "@/lib/components/public";
    import { SongRequestForm } from "@/lib/widgets/public";
    import SongCoverLightbox from "./SongCoverLightbox.svelte";
    import SongTitleTooltip from "./SongTitleTooltip.svelte";
    import { player, toggleAudio, setVolume } from "@/lib/stores";
    import {
        listenForOAuthAction,
        OAuthAction,
        resolvePlaceholderImage,
        resolveSongCoverThumbnail,
        themeClass,
    } from "@/lib/utils";

    export let onair = null;
    export let stream = null;
    export let oauth = {};

    $: air = onair?.data?.[0] ?? {};
    $: currentSong = stream?.current_song ?? {};
    $: canRender = Boolean(onair?.data?.[0]);
    $: hasActiveHost = air?.execution_mode === "live";
    $: canRequestSong = hasActiveHost && air?.allows_song_requests;

    function openRequestModal() {
        if (air?.song_requests_blocked) {
            toast.error("Você está bloqueado de fazer pedidos", { id: "song-request-blocked" });
            return;
        }

        modalRef?.open();
    }

    let modalRef;
    let coverLightboxOpen = false;

    onMount(() =>
        listenForOAuthAction(
            OAuthAction.OPEN_SONG_REQUEST,
            () => openRequestModal(),
        ),
    );

    $: playerData = {
        program: {
            name: air?.program?.name,
            image: air?.program?.image,
        },
        host: {
            nickname: air?.host?.nickname ?? air?.program?.host?.nickname,
            avatar: air?.host?.avatar ?? air?.program?.host?.avatar,
            gender: air?.host?.gender ?? air?.program?.host?.gender,
        },
        executionMode: air?.execution_mode,
        currentSong: {
            cover: currentSong.cover,
            music: currentSong.music,
        },
    };

    $: status = getStatus(playerData.executionMode, playerData.host.gender);

    const openSongRequest = () => {
        if (canRequestSong) {
            openRequestModal();
        }
    };

    const openCoverLightbox = () => {
        coverLightboxOpen = true;
    };

    const closeCoverLightbox = () => {
        coverLightboxOpen = false;
    };

    function getStatus(mode, gender) {
        if (mode === "auto_dj") {
            return { label: "Playlist automática", icon: "/svg/robot.svg" };
        }

        if (mode === "playlist") {
            return { label: "Playlist personalizada", icon: "/svg/disc.svg" };
        }

        if (mode === "live") {
            return {
                label: `Locut${gender === "male" ? "or" : "ora"} ao vivo`,
                icon: "/svg/onair.svg",
            };
        }

        return { label: "Programa agendado", icon: "/svg/disc.svg" };
    }
</script>

<CustomModal bind:this={modalRef}>
    <div slot="content" let:close>
        {#if canRequestSong}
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
    cover={playerData.currentSong.cover}
    music={playerData.currentSong.music}
    close={closeCoverLightbox}
/>

{#if canRender}
<!-- Phone player -->
<section class="mt-2 container-page md:hidden">
    <div class="relative w-full overflow-hidden rounded-2xl border border-suspense-aurora/15 bg-gradient-to-b from-blue-ocean/45 via-blue-night/80 to-blue-night/95 shadow-[inset_0_1px_0_rgba(255,255,255,0.12),0_20px_50px_rgba(0,0,0,0.45)] backdrop-blur-md">
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <div class="absolute -top-20 -left-16 size-56 rounded-full bg-blue-skywave/20 blur-3xl"></div>
            <div class="absolute top-16 -right-16 size-52 rounded-full bg-orange-amber/15 blur-3xl"></div>
            <div class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-blue-skywave/60 to-transparent"></div>
        </div>

        <div class="relative p-4 min-[500px]:p-5">
            <!-- Top status bar -->
            <div class="mb-4 flex items-center justify-between gap-2">
                <div class={[
                    "flex h-7 min-w-0 items-center gap-1.5 rounded-full px-3 shadow-sm",
                    { "bg-neutral-gray/90": playerData.executionMode === "auto_dj" || playerData.executionMode === "playlist" },
                    { "bg-green-mint": playerData.executionMode === "live" },
                    { "bg-orange-amber": playerData.executionMode === "scheduled" },
                ]}>
                    <img
                        src={status.icon}
                        alt=""
                        aria-hidden="true"
                        class="size-3.5 shrink-0 object-contain filter-suspense-aurora"
                    />
                    <span class="truncate font-noto-sans text-[10px] font-extrabold uppercase italic text-suspense-aurora">
                        {status.label}
                    </span>
                </div>

                <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-orange-amber/35 bg-orange-amber/15 px-2.5 py-1 font-noto-sans text-[10px] font-extrabold uppercase tracking-wider text-orange-amber">
                    <span class={["size-1.5 rounded-full bg-orange-amber", { "motion-safe:animate-pulse": playerData.executionMode === "live" }]}></span>
                    No ar
                </span>
            </div>

            <!-- Hero stage -->
            <div class="relative mb-4 grid min-h-56 grid-cols-[minmax(0,1fr)_10rem] items-end gap-3 min-[500px]:min-h-72 min-[500px]:grid-cols-[minmax(0,1fr)_14.5rem]">
                <div class="relative z-10 my-auto min-w-0 pb-3">
                    <p class="mb-2 font-noto-sans text-[10px] font-extrabold uppercase tracking-[0.18em] text-orange-amber min-[500px]:text-xs">
                        Agora na Akiba
                    </p>
                    <img
                        src={resolvePlaceholderImage(playerData.program.image, "program")}
                        alt={playerData.program.name || "Programa no ar"}
                        class="mb-5 max-h-24 w-full max-w-[16rem] object-contain object-left min-[500px]:max-h-32 min-[500px]:max-w-[20rem]"
                        width="320"
                        height="128"
                    />

                    <div class="inline-flex max-w-full flex-col rounded-xl border border-suspense-aurora/12 bg-blue-night/50 px-3.5 py-2 backdrop-blur-sm min-[500px]:min-w-[12rem] min-[500px]:px-5 min-[500px]:py-3">
                        <span class="font-noto-sans text-[9px] font-bold uppercase tracking-widest text-suspense-aurora/55 min-[500px]:text-[10px]">
                            Com DJ
                        </span>
                        <span class="truncate font-noto-sans text-base font-extrabold uppercase italic text-blue-skywave min-[500px]:text-xl">
                            {playerData.host.nickname}
                        </span>
                    </div>
                </div>

                <div class="relative flex h-full items-end justify-center">
                    <div class="absolute bottom-2 h-36 w-36 rounded-full bg-blue-skywave/25 blur-2xl min-[500px]:h-48 min-[500px]:w-48"></div>
                    <img
                        src={resolvePlaceholderImage(playerData.host.avatar, "avatar", playerData.host.gender)}
                        alt={playerData.host.nickname || "Locutor atual"}
                        class="relative z-10 max-h-60 w-full object-contain object-bottom drop-shadow-[0_10px_22px_rgba(0,0,0,0.5)] min-[500px]:max-h-76"
                        width="232"
                        height="304"
                    />
                </div>
                <div class="pointer-events-none absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-suspense-aurora/20 to-transparent"></div>
            </div>

            <!-- Now playing deck -->
            <div class="mb-5 flex items-center gap-3 rounded-xl border border-suspense-aurora/12 bg-blue-night/55 p-2.5 shadow-[inset_0_1px_0_rgba(255,255,255,0.08)] backdrop-blur-md">
                <button
                    type="button"
                    class={[
                        "group/cover relative size-14 shrink-0 cursor-zoom-in overflow-hidden rounded-full bg-blue-ocean p-0.5 ring-2 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                        { "ring-blue-skywave/60 shadow-[0_0_16px_rgba(0,145,255,0.35)]": $player.playing },
                        { "ring-suspense-aurora/20": !$player.playing },
                    ]}
                    aria-label="Ver capa da música em tela cheia"
                    on:click={openCoverLightbox}
                >
                    <img
                        src={resolveSongCoverThumbnail(playerData.currentSong.cover)}
                        alt={playerData.currentSong.music ? `Capa da música ${playerData.currentSong.music}` : "Capa da música atual"}
                        class={[
                            "h-full w-full rounded-full object-cover transition duration-300 ease-out group-hover/cover:scale-[1.06] motion-reduce:transform-none motion-reduce:transition-none",
                            { "motion-safe:animate-[spin_14s_linear_infinite]": $player.playing && !$player.loading },
                        ]}
                        width="56"
                        height="56"
                    />
                    <span class="pointer-events-none absolute inset-0 m-auto size-3 rounded-full border border-suspense-aurora/30 bg-blue-night/80" aria-hidden="true"></span>
                </button>
                <div class="min-w-0 flex-1">
                    <div class="mb-0.5 flex items-center justify-between gap-2">
                        <p class="font-noto-sans text-[9px] font-extrabold uppercase italic tracking-wider text-orange-amber">
                            Tocando agora
                        </p>
                        {#if $player.playing && !$player.loading}
                            <div class="flex h-3 items-end gap-0.5" aria-hidden="true">
                                {#each ($player.waveLevels ?? []).slice(0, 10) as level, i}
                                    <span
                                        class={[
                                            "w-0.5 rounded-full transition-all duration-75",
                                            i % 2 === 0 ? "bg-blue-skywave" : "bg-orange-amber",
                                        ]}
                                        style={`height: ${Math.max(20, Math.round(20 + (level ?? 0.2) * 80))}%;`}
                                    ></span>
                                {/each}
                            </div>
                        {/if}
                    </div>
                    <SongTitleTooltip
                        music={playerData.currentSong.music}
                        titleClass="line-clamp-2 font-song-title text-xs font-bold uppercase italic leading-4 text-suspense-aurora/90"
                    />
                </div>
            </div>

            <!-- Controls row -->
            <div class="flex flex-col gap-3 min-[500px]:flex-row min-[500px]:items-center min-[500px]:gap-4">
                <div class="grid flex-1 grid-cols-[4.25rem_minmax(0,1fr)] items-center gap-4">
                    <button
                        type="button"
                        aria-label={$player.loading ? "Carregando rádio" : $player.playing ? "Pausar rádio" : "Tocar rádio"}
                        aria-busy={$player.loading}
                        disabled={$player.loading && !$player.playing}
                        class={[
                            "relative flex size-17 cursor-pointer items-center justify-center rounded-full shadow-xl transition duration-200 ease-out hover:scale-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric motion-reduce:transform-none motion-reduce:transition-none",
                            { "bg-orange-amber shadow-orange-amber/25": !$player.playing },
                            { "bg-blue-skywave shadow-blue-skywave/30 ring-4 ring-blue-skywave/20": $player.playing },
                            { "cursor-wait": $player.loading },
                        ]}
                        on:click={toggleAudio}
                    >
                        <span class="absolute inset-1.5 rounded-full border border-blue-night/15"></span>
                        {#if $player.loading}
                            <LoadingSpinner class="relative" size="md" tone="dark" label="Carregando rádio" />
                        {:else}
                            <img
                                src={$player.playing ? "/svg/pause.svg" : "/svg/play.svg"}
                                alt=""
                                aria-hidden="true"
                                class="relative w-5"
                            />
                        {/if}
                    </button>
                    <div class="min-w-0 flex-1 rounded-xl border border-suspense-aurora/10 bg-blue-night/40 px-3.5 py-2.5">
                        <div class="mb-2 flex items-center justify-between">
                            <label for="mobile-player-volume" class="font-noto-sans text-[10px] font-extrabold uppercase tracking-wider text-suspense-aurora/60">
                                {$player.loading ? "Conectando..." : $player.playing ? "Volume · Tocando" : "Volume · Pausado"}
                            </label>
                            <span class={[
                                "font-noto-sans text-[10px] font-extrabold",
                                { "text-orange-amber": !$player.playing },
                                { "text-blue-skywave": $player.playing },
                            ]}>
                                {Math.round($player.volume * 100)}%
                            </span>
                        </div>
                        <input
                            id="mobile-player-volume"
                            name="volume"
                            type="range"
                            min="0"
                            max="1"
                            step="0.01"
                            value={$player.volume}
                            class={[
                                "h-1.5 w-full cursor-pointer rounded-full",
                                { "accent-orange-amber": !$player.playing },
                                { "accent-blue-skywave": $player.playing },
                            ]}
                            on:input={(event) => setVolume(event.currentTarget.value)}
                        />
                    </div>
                </div>

                <!-- Song request CTA -->
                <button
                    type="button"
                    class="w-full shrink-0 rounded-full border border-orange-citric/50 bg-orange-citric/10 px-5 py-3 text-center font-noto-sans text-sm font-extrabold uppercase italic tracking-wide text-blue-skywave transition hover:bg-orange-citric/20 active:scale-[0.98] disabled:cursor-not-allowed disabled:border-suspense-aurora/15 disabled:bg-blue-night/35 disabled:text-suspense-aurora/35 disabled:active:scale-100 min-[500px]:w-auto min-[500px]:px-6"
                    disabled={!canRequestSong}
                    on:click={openSongRequest}
                >
                    Faça seu <strong class={[
                        { "text-orange-citric": canRequestSong },
                        { "text-suspense-aurora/35": !canRequestSong },
                    ]}>pedido</strong>
                </button>
            </div>
        </div>
    </div>
</section>
{/if}

<!-- Tablet player -->
{#if canRender}
<section class="container-page hidden md:block">
    <div class="relative w-full overflow-hidden rounded-xl border border-suspense-aurora/12 bg-blue-ocean/25 shadow-2xl">
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <div class="absolute inset-0 bg-gradient-to-r from-blue-skywave/12 via-transparent to-blue-skywave/15"></div>
            <div class="absolute -left-24 -top-24 size-64 rounded-full bg-blue-skywave/10 blur-3xl"></div>
        </div>

        <div class="relative grid grid-cols-[minmax(0,1.2fr)_minmax(16.5rem,0.8fr)] items-stretch gap-6 p-6 lg:gap-8 lg:p-7">
            <div class="flex min-w-0 flex-col justify-between">
                <div class="flex items-center justify-between gap-4">
                    <div class={[
                        "min-w-0 h-8 px-3.5 flex items-center gap-2 rounded-full shadow-sm",
                        { "bg-neutral-gray": playerData.executionMode === "auto_dj" || playerData.executionMode === "playlist" },
                        { "bg-green-mint": playerData.executionMode === "live" },
                        { "bg-orange-amber": playerData.executionMode === "scheduled" },
                    ]}>
                        <img
                            src={status.icon}
                            alt=""
                            aria-hidden="true"
                            class="size-4 shrink-0 object-contain filter-suspense-aurora"
                        />
                        <span class={["truncate text-[10px] font-noto-sans font-extrabold uppercase italic", themeClass("text", "suspense-aurora", { fixed: true })]}>
                            {status.label}
                        </span>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-orange-amber/15 px-2.5 py-1 text-orange-amber text-[10px] font-noto-sans font-extrabold uppercase tracking-wider">
                        <span class={["size-1.5 rounded-full bg-orange-amber", { "motion-safe:animate-pulse": playerData.executionMode === "live" }]}></span>
                        No ar
                    </span>
                </div>

                <div class="mt-4 grid flex-1 grid-cols-[minmax(0,1fr)_12.5rem] items-end gap-3 min-[900px]:grid-cols-[minmax(0,1fr)_16rem] lg:grid-cols-[minmax(0,1fr)_19rem] lg:gap-4">
                    <div class="relative z-10 my-auto min-w-0 pb-2">
                        <p class="mb-2 text-orange-amber text-xs font-noto-sans font-extrabold uppercase tracking-[0.18em]">
                            Agora na Akiba
                        </p>
                        <img
                            src={resolvePlaceholderImage(playerData.program.image, "program")}
                            alt={playerData.program.name || "Programa no ar"}
                            class="mb-5 w-full max-w-[18rem] max-h-28 object-contain object-left lg:max-w-[20rem] lg:max-h-32"
                            width="320"
                            height="128"
                        />

                        <div class="inline-flex w-full max-w-[30rem] flex-col rounded-xl border border-suspense-aurora/12 bg-blue-night/50 px-3 py-2 backdrop-blur-sm lg:px-6 lg:py-3.5">
                            <span class="text-suspense-aurora/55 text-[10px] font-noto-sans font-bold uppercase tracking-widest">
                                Com DJ
                            </span>
                            <span class="truncate text-blue-skywave text-base font-noto-sans font-extrabold uppercase italic lg:text-2xl">
                                {playerData.host.nickname}
                            </span>
                        </div>
                    </div>

                    <div class="relative flex h-full min-h-68 items-end justify-center lg:min-h-88">
                        <div class="absolute bottom-4 size-44 rounded-full bg-blue-skywave/20 blur-3xl lg:size-60"></div>
                        <img
                            src={resolvePlaceholderImage(playerData.host.avatar, "avatar", playerData.host.gender)}
                            alt={playerData.host.nickname || "Locutor atual"}
                            class="relative z-10 -mb-6 w-52 max-h-72 object-contain object-bottom drop-shadow-[0_10px_24px_rgba(0,0,0,0.45)] min-[900px]:w-64 min-[900px]:max-h-84 lg:-mb-7 lg:w-80 lg:max-h-[26rem]"
                            width="320"
                            height="416"
                        />
                    </div>
                </div>
            </div>

            <div class="flex min-w-0 flex-col justify-between gap-5 border-l border-suspense-aurora/10 pl-6 lg:pl-7">
                <div class="flex items-center gap-3 rounded-xl border border-suspense-aurora/12 bg-blue-night/55 p-3 shadow-[inset_0_1px_0_rgba(255,255,255,0.08)] backdrop-blur-md">
                    <button
                        type="button"
                        class={[
                            "group/cover relative size-14 shrink-0 cursor-zoom-in overflow-hidden rounded-full bg-blue-ocean p-0.5 ring-2 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                            { "ring-blue-skywave/60 shadow-[0_0_16px_rgba(0,145,255,0.35)]": $player.playing },
                            { "ring-suspense-aurora/20": !$player.playing },
                        ]}
                        aria-label="Ver capa da música em tela cheia"
                        on:click={openCoverLightbox}
                    >
                        <img
                            src={resolveSongCoverThumbnail(playerData.currentSong.cover)}
                            alt={playerData.currentSong.music ? `Capa da música ${playerData.currentSong.music}` : "Capa da música atual"}
                            class={[
                                "h-full w-full rounded-full object-cover opacity-95 transition duration-300 ease-out group-hover/cover:scale-[1.06] motion-reduce:transform-none motion-reduce:transition-none",
                                { "motion-safe:animate-[spin_14s_linear_infinite]": $player.playing && !$player.loading },
                            ]}
                            width="56"
                            height="56"
                        />
                        <span class="pointer-events-none absolute inset-0 m-auto size-3 rounded-full border border-suspense-aurora/30 bg-blue-night/80" aria-hidden="true"></span>
                    </button>
                    <div class="min-w-0 flex-1">
                        <div class="mb-0.5 flex items-center justify-between gap-2">
                            <p class="text-orange-amber text-[9px] font-noto-sans font-extrabold uppercase italic tracking-wider">
                                Tocando agora
                            </p>
                            {#if $player.playing && !$player.loading}
                                <div class="flex h-3 items-end gap-0.5" aria-hidden="true">
                                    {#each ($player.waveLevels ?? []).slice(0, 8) as level, i}
                                        <span
                                            class={[
                                                "w-0.5 rounded-full transition-all duration-75",
                                                i % 2 === 0 ? "bg-blue-skywave" : "bg-orange-amber",
                                            ]}
                                            style={`height: ${Math.max(20, Math.round(20 + (level ?? 0.2) * 80))}%;`}
                                        ></span>
                                    {/each}
                                </div>
                            {/if}
                        </div>
                        <SongTitleTooltip
                            music={playerData.currentSong.music}
                            titleClass="line-clamp-2 text-suspense-aurora/90 text-sm leading-4 font-song-title font-bold uppercase italic"
                        />
                    </div>
                </div>

                <div class="flex flex-col items-center gap-2 py-1">
                    <button
                        type="button"
                        aria-label={$player.loading ? "Carregando rádio" : $player.playing ? "Pausar rádio" : "Tocar rádio"}
                        aria-busy={$player.loading}
                        disabled={$player.loading && !$player.playing}
                        class={[
                            "relative size-18 cursor-pointer rounded-full flex items-center justify-center shadow-xl transition duration-200 ease-out hover:scale-105 active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric motion-reduce:transform-none motion-reduce:transition-none",
                            { "bg-orange-amber shadow-orange-amber/25": !$player.playing },
                            { "bg-blue-skywave shadow-blue-skywave/30 ring-4 ring-blue-skywave/20": $player.playing },
                            { "cursor-wait": $player.loading },
                        ]}
                        on:click={toggleAudio}
                    >
                        <span class="absolute inset-2 rounded-full border border-blue-night/15"></span>
                        {#if $player.loading}
                            <LoadingSpinner class="relative" size="lg" tone="dark" label="Carregando rádio" />
                        {:else}
                            <img
                                src={$player.playing ? "/svg/pause.svg" : "/svg/play.svg"}
                                alt=""
                                aria-hidden="true"
                                class="relative w-6"
                            />
                        {/if}
                    </button>
                    <span class="font-noto-sans text-[10px] font-extrabold uppercase tracking-widest text-suspense-aurora/50">
                        {$player.loading ? "Conectando..." : $player.playing ? "Tocando" : "Clique para ouvir"}
                    </span>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <label for="tablet-player-volume" class="text-suspense-aurora/55 text-[10px] font-noto-sans font-extrabold uppercase tracking-wider">
                            Volume
                        </label>
                        <span class={[
                            "text-[10px] font-noto-sans font-extrabold",
                            { "text-orange-amber": !$player.playing },
                            { "text-blue-skywave": $player.playing },
                        ]}>
                            {Math.round($player.volume * 100)}%
                        </span>
                    </div>
                    <input
                        id="tablet-player-volume"
                        name="volume"
                        type="range"
                        min="0"
                        max="1"
                        step="0.01"
                        value={$player.volume}
                        class={[
                            "w-full h-1.5 rounded-full cursor-pointer",
                            { "accent-orange-amber": !$player.playing },
                            { "accent-blue-skywave": $player.playing },
                        ]}
                        on:input={(event) => setVolume(event.currentTarget.value)}
                    />
                </div>

                <button
                    type="button"
                    class="w-full rounded-full border border-suspense-aurora/25 px-5 py-2.5 text-center font-noto-sans text-sm font-extrabold uppercase italic text-blue-skywave transition hover:border-orange-citric/60 active:scale-[0.98] disabled:cursor-not-allowed disabled:border-suspense-aurora/15 disabled:bg-blue-night/30 disabled:text-suspense-aurora/35 disabled:active:scale-100"
                    disabled={!canRequestSong}
                    on:click={openSongRequest}
                >
                    Faça seu <strong class={[
                        { "text-orange-citric": canRequestSong },
                        { "text-suspense-aurora/35": !canRequestSong },
                    ]}>pedido</strong>
                </button>
            </div>
        </div>
    </div>
</section>
{/if}
