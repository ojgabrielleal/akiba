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
<!-- Compact Live Radio Card (Mobile & Tablet) -->
<section class="container-page mt-2 pb-0 lg:hidden">
    <div class="relative w-full overflow-hidden rounded-3xl border border-suspense-aurora/12 bg-gradient-to-b from-blue-ocean/40 via-blue-night/95 to-blue-night shadow-[0_20px_50px_rgba(0,0,0,0.45)]">
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <div class="absolute -top-20 -right-16 size-56 rounded-full bg-orange-amber/12 blur-3xl"></div>
            <div class="absolute -bottom-20 -left-16 size-56 rounded-full bg-blue-skywave/12 blur-3xl"></div>
        </div>

        <div class="relative flex flex-col gap-4 p-4 sm:p-5 md:p-6">
            <!-- Top status bar -->
            <div class="flex items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-2">
                    <span class={[
                        "inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full px-3 font-noto-sans text-[11px] font-extrabold uppercase italic tracking-wide",
                        themeClass("text", "blue-night", { fixed: true }),
                        { "bg-neutral-gray": playerData.executionMode === "auto_dj" || playerData.executionMode === "playlist" },
                        { "bg-green-mint": playerData.executionMode === "live" },
                        { "bg-orange-amber": playerData.executionMode === "scheduled" },
                    ]}>
                        <img
                            src={status.icon}
                            alt=""
                            aria-hidden="true"
                            class="size-4 shrink-0 object-contain brightness-0"
                        />
                        {playerData.executionMode === "live" ? "Ao vivo" : status.label}
                    </span>
                </div>

                <span class="shrink-0 font-noto-sans text-xs font-bold uppercase tracking-wider text-suspense-aurora/45">
                    No ar
                </span>
            </div>

            <!-- Main row: Avatar + Program/DJ (+ Track on tablet) -->
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:gap-6">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <div class="size-16 shrink-0 overflow-hidden rounded-full border-2 border-suspense-aurora/20 bg-blue-ocean shadow-md sm:size-18">
                        <img
                            src={resolvePlaceholderImage(playerData.host.avatar, "avatar", playerData.host.gender)}
                            alt={playerData.host.nickname || "Locutor atual"}
                            class="h-full w-full scale-[1.6] origin-top object-cover object-top"
                            width="72"
                            height="72"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-noto-sans text-lg font-extrabold uppercase leading-tight text-suspense-aurora sm:text-xl">
                            {playerData.program.name || "Rede Akiba"}
                        </p>
                        <p class="mt-1 truncate font-noto-sans text-sm font-extrabold leading-tight text-orange-amber">
                            {playerData.host.nickname}
                        </p>
                    </div>
                </div>

                <hr class="border-0 border-t border-suspense-aurora/12 md:hidden" />

                <!-- Current Track -->
                <div class="flex min-w-0 flex-1 items-center gap-3 pt-0.5 md:border-l md:border-suspense-aurora/12 md:pl-6 md:pt-0">
                    <button
                        type="button"
                        class="size-14 shrink-0 cursor-zoom-in overflow-hidden rounded-xl border border-suspense-aurora/15 bg-blue-ocean focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric sm:size-16"
                        aria-label="Ver capa da música em tela cheia"
                        on:click={openCoverLightbox}
                    >
                        <img
                            src={resolveSongCoverThumbnail(playerData.currentSong.cover)}
                            alt={playerData.currentSong.music ? `Capa da música ${playerData.currentSong.music}` : "Capa da música atual"}
                            class="h-full w-full object-cover"
                            width="64"
                            height="64"
                        />
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="mb-0.5 font-noto-sans text-[10px] font-extrabold uppercase tracking-wider text-orange-amber">
                            Tocando agora
                        </p>
                        <SongTitleTooltip
                            music={playerData.currentSong.music}
                            titleClass="line-clamp-2 font-song-title text-sm font-bold uppercase italic leading-snug text-suspense-aurora/85"
                        />
                    </div>
                </div>
            </div>

            <!-- Full-width action CTA -->
            {#if !$player.playing}
                <button
                    type="button"
                    disabled={$player.loading}
                    class="song-request-active mt-1 flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-orange-citric to-orange-amber px-4 py-3.5 font-noto-sans text-sm font-black uppercase tracking-wide text-suspense-aurora shadow-lg shadow-orange-citric/40 transition hover:brightness-110 active:scale-[0.99] disabled:opacity-70"
                    on:click={toggleAudio}
                >
                    <img src="/svg/volume.svg" alt="" aria-hidden="true" class="size-4.5 filter-suspense-aurora" />
                    <span>{$player.loading ? "Conectando..." : "Toque para ouvir"}</span>
                </button>
            {:else if hasActiveHost && canRequestSong}
                <button
                    type="button"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-orange-citric to-orange-amber px-4 py-3 font-noto-sans text-sm font-black uppercase tracking-wide text-suspense-aurora shadow-lg shadow-orange-amber/20 transition hover:brightness-105 active:scale-[0.99]"
                    on:click={openSongRequest}
                >
                    <span>Faça o seu pedido</span>
                </button>
            {:else if hasActiveHost}
                <div class="flex w-full items-center justify-center gap-2 rounded-xl border border-suspense-aurora/15 bg-blue-night/50 px-4 py-2.5 font-noto-sans text-xs font-extrabold uppercase tracking-wider text-suspense-aurora/55">
                    <span>Pedidos fechados</span>
                </div>
            {/if}
        </div>
    </div>
</section>
{/if}
