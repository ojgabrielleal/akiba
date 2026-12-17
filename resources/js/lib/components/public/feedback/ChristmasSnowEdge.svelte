<script>
    import { isChristmasSeason } from "@/lib/utils";

    export let variant = "line"; // "line" | "bar"

    const active = isChristmasSeason();
</script>

{#if active}
    {#if variant === "bar"}
        <svg
            class="pointer-events-none absolute inset-x-0 -top-[5px] z-20 h-[20px] w-full select-none drop-shadow-[0_2px_3px_rgba(0,15,45,0.28)]"
            viewBox="0 0 1200 24"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                d="M0 6 Q45 1 95 5 T205 4 T330 6 T460 2 T590 5 T725 3 T855 6 T985 2 T1110 5 Q1160 3 1200 6
                   L1200 10
                   Q1175 10 1165 15 Q1158 19 1150 14 Q1140 9 1110 10
                   Q1065 10 1048 16 Q1040 21 1031 15 Q1022 9 980 10
                   Q930 10 912 18 Q904 23 894 17 Q884 10 835 10
                   Q785 10 768 15 Q760 20 752 14 Q742 9 695 10
                   Q640 10 622 18 Q614 23 604 16 Q594 10 545 10
                   Q495 10 478 16 Q470 21 460 15 Q450 9 400 10
                   Q350 10 332 18 Q324 23 314 16 Q304 10 255 10
                   Q205 10 188 15 Q180 20 172 14 Q162 9 115 10
                   Q70 10 52 17 Q44 21 35 15 Q25 10 0 10 Z"
                fill="rgba(240, 249, 255, 0.92)"
            />
        </svg>
    {:else}
        <svg
            class="pointer-events-none absolute inset-x-0 -top-[5px] h-[6px] w-full select-none"
            viewBox="0 0 800 8"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                d="M35 8 Q65 2 105 5 Q130 6 155 8 Z M260 8 Q305 1 360 5 Q390 7 420 8 Z M555 8 Q595 2 645 5 Q685 6 720 8 Z"
                fill="rgba(238, 248, 255, 0.82)"
            />
        </svg>
    {/if}
{/if}
