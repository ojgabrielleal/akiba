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
            class="pointer-events-none absolute inset-x-0 -top-[4px] h-[11px] w-full select-none"
            viewBox="0 0 800 14"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                d="M40 5 Q65 1 95 4 Q115 5 135 5 Q122 6 115 9 Q110 12 105 9 Q99 6 82 6 Q72 6 66 10 Q62 12 58 9 Q53 6 40 5 Z
                   M285 5 Q325 1 365 4 Q390 5 410 5 Q396 6 388 10 Q383 13 377 9 Q370 6 342 6 Q330 6 324 9 Q319 11 314 8 Q307 6 285 5 Z
                   M575 5 Q610 1 650 4 Q675 5 695 5 Q680 6 672 9 Q667 12 661 9 Q654 6 628 6 Q618 6 612 10 Q608 12 603 9 Q597 6 575 5 Z"
                fill="rgba(240, 249, 255, 0.86)"
            />
        </svg>
    {/if}
{/if}
