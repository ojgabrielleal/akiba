<script>
    import { EditorialTitle } from "@/lib/components/public";
    import { resolvePlaceholderImage } from "@/lib/utils";

    export let ranking = null;

    const rankingCards = [
        {
            position: "1º",
            wrapper: "flex justify-center lg:col-span-2",
        },
        {
            position: "2º",
            wrapper: "flex justify-center lg:justify-end",
        },
        {
            position: "3º",
            wrapper: "flex justify-center lg:justify-start",
        },
    ];

    $: songs = ranking?.data ?? ranking ?? [];
    $: remaining = songs.slice(3, 10);
</script>

<section
    class="radio-ranking-background relative bg-blue-marinho"
    style="--ranking-background: url('/img/pages/radio/backgrounds/music_ranking.svg'); --ranking-mobile-background: url('/img/pages/radio/backgrounds/music_ranking_mobile.svg');"
>
    <EditorialTitle title="Akiba Ranking" compact topSpacing="" />

    <div class="container-page relative z-10 pt-12 pb-20 lg:pt-24 lg:pb-20">
        <ol class="grid grid-cols-1 gap-5 lg:grid-cols-2 lg:gap-15">
            {#each rankingCards as card, index}
                {#if songs[index]}
                    <li class={card.wrapper}>
                        <div class="relative min-h-36 w-full max-w-130 rounded-md bg-orange-amber py-4 pl-4 pr-24 sm:h-33 sm:min-h-0 sm:py-3 sm:pl-28 sm:pr-36 lg:px-15">
                            <div class="absolute top-1/2 hidden -translate-y-1/2 items-center justify-center bg-contain bg-no-repeat font-noto-sans font-extrabold uppercase italic text-suspense-aurora sm:left-4 sm:flex sm:h-18 sm:w-18 sm:pl-2 sm:pt-1 sm:text-[2rem] lg:-left-12 lg:h-23 lg:w-23 lg:pl-3 lg:text-[2.6rem]" style="background-image: url('/svg/star.svg')" aria-label={`${card.position} lugar`}>
                                {card.position}
                            </div>
                            <img
                                src={resolvePlaceholderImage(songs[index].ranking.image, "avatar")}
                                alt={`Imagem do ranking da música ${songs[index].name}`}
                                class="absolute bottom-0 right-0 h-24 w-24 object-contain sm:h-40 sm:w-40"
                                width="160"
                                height="160"
                            />
                            <h2 class="mb-5 h-10 max-w-full font-noto-sans text-base font-extrabold uppercase italic leading-5 text-blue-marinho sm:w-[18rem] sm:text-xl sm:leading-[1.3rem]">
                                {songs[index].name}
                            </h2>
                            <div class="max-w-full truncate pr-2 font-noto-sans text-sm text-blue-marinho sm:w-[18rem]">
                                <span class="font-medium">
                                    Cantor/Banda:
                                </span>
                                {songs[index].artist}
                            </div>
                            <div class="max-w-full truncate pr-2 font-noto-sans text-sm text-blue-marinho sm:w-[18rem]">
                                <span class="font-medium">
                                    Anime:
                                </span>
                                {songs[index].anime?.name ?? songs[index].production}
                            </div>
                        </div>
                    </li>
                {/if}
            {/each}
        </ol>

        {#if remaining.length > 0}
            <ol class="mt-10 grid grid-cols-1 gap-x-15 gap-y-6 pl-5 md:grid-cols-2 md:pl-0 lg:grid-cols-3 lg:gap-y-10" start="4">
                {#each remaining as music, index}
                    <li class={["flex justify-center", index === 6 ? "lg:col-start-2" : ""]}>
                        <div class="relative w-full rounded-md bg-gradient-blue-cerulean-glow py-4 pl-10 pr-4 font-noto-sans text-suspense-aurora sm:pl-12">
                            <span class="absolute left-0 top-1/2 flex size-13 -translate-x-1/2 -translate-y-1/2 flex-col items-center justify-center rounded-full border-4 border-blue-marinho bg-orange-amber text-center font-noto-sans font-black italic leading-none text-blue-marinho sm:size-16">
                                <span class="text-lg sm:text-xl">{index + 4}º</span>
                                <span class="block w-full text-center text-[0.5rem] uppercase not-italic">Lugar</span>
                            </span>
                            <h3 class="line-clamp-2 min-h-9 text-base font-black italic uppercase leading-5">
                                {music.name}
                            </h3>
                            <p class="mt-3 truncate text-xs font-normal uppercase">
                                <span class="font-medium">
                                    Cantor / Banda:
                                </span>
                                {music.artist}
                            </p>
                            <p class="mt-1 truncate text-xs font-normal uppercase">
                                <span class="font-medium">
                                    Anime:
                                </span>
                                {music.anime?.name ?? music.production}
                            </p>
                        </div>
                    </li>
                {/each}
            </ol>
        {/if}
    </div>
</section>

<style>
    .radio-ranking-background {
        overflow: hidden;
    }

    .radio-ranking-background::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: 0;
        background-image: var(--ranking-mobile-background);
        background-position: center top;
        background-repeat: no-repeat;
        background-size: cover;
        filter: var(--public-background-texture-filter);
        pointer-events: none;
    }

    @media (min-width: 1024px) {
        .radio-ranking-background::before {
            background-image: var(--ranking-background);
            background-position: center top;
            background-repeat: repeat-y;
            background-size: 100% auto;
        }
    }
</style>
