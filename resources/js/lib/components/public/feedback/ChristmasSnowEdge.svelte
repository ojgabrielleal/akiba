<script>
    import { isChristmasSeason } from "@/lib/utils";

    export let variant = "line"; // "line" | "bar"

    const active = isChristmasSeason();
</script>

{#if active}
    {#if variant === "bar"}
        <svg
            class="pointer-events-none absolute inset-x-0 -top-[6px] z-20 h-[9px] w-full select-none"
            viewBox="0 0 1200 12"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <path
                d="M0 12 L0 7 Q45 2 95 6 T205 5 T330 7 T460 3 T590 6 T725 4 T855 7 T985 3 T1110 6 Q1160 4 1200 7 L1200 12 Z"
                fill="rgba(238, 248, 255, 0.88)"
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
