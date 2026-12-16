<script>
    import { isChristmasSeason } from "@/lib/utils";

    const active = isChristmasSeason();

    const bulbs = [
        { color: "#ff4d5a", glow: "rgba(255, 77, 90, 0.78)", delay: "0s", duration: "2.4s" },
        { color: "#ffd166", glow: "rgba(255, 209, 102, 0.82)", delay: "0.4s", duration: "2.8s" },
        { color: "#38bdf8", glow: "rgba(56, 189, 248, 0.8)", delay: "0.9s", duration: "2.2s" },
        { color: "#34d399", glow: "rgba(52, 211, 153, 0.78)", delay: "1.3s", duration: "2.6s" },
        { color: "#ff9f1c", glow: "rgba(255, 159, 28, 0.82)", delay: "0.7s", duration: "3.0s" },
    ];

    const bulbCount = 28;
    const items = Array.from({ length: bulbCount }, (_, i) => ({
        ...bulbs[i % bulbs.length],
        offsetY: Math.round(Math.sin((i / (bulbCount - 1)) * Math.PI * 6) * 3.5),
    }));
</script>

{#if active}
    <div
        class="pointer-events-none relative z-30 h-5 w-full select-none overflow-hidden"
        aria-hidden="true"
    >
        <div class="christmas-wire absolute inset-x-0 top-0 h-[2px] bg-white/15"></div>

        <ul class="mx-auto flex h-full w-full max-w-[1600px] items-start justify-between px-3 sm:px-6">
            {#each items as item, idx}
                <li
                    class="relative flex flex-col items-center {idx % 2 === 1 ? 'hidden sm:flex' : 'flex'}"
                    style="transform: translateY({item.offsetY}px);"
                >
                    <span class="h-1.5 w-[2px] rounded-full bg-slate-500/80"></span>
                    <span
                        class="christmas-bulb h-2.5 w-2 rounded-full motion-reduce:animate-none"
                        style="
                            --bulb-color: {item.color};
                            --bulb-glow: {item.glow};
                            animation-delay: {item.delay};
                            animation-duration: {item.duration};
                        "
                    ></span>
                </li>
            {/each}
        </ul>
    </div>
{/if}

<style>
    .christmas-bulb {
        background: radial-gradient(circle at 35% 30%, #ffffff 0%, var(--bulb-color) 55%, var(--bulb-color) 100%);
        box-shadow:
            0 0 6px 1px var(--bulb-glow),
            0 0 14px 2px var(--bulb-glow);
        animation-name: christmas-twinkle;
        animation-timing-function: ease-in-out;
        animation-iteration-count: infinite;
    }

    @keyframes christmas-twinkle {
        0%, 100% {
            opacity: 0.95;
            transform: scale(1);
            filter: brightness(1.1);
        }
        50% {
            opacity: 0.42;
            transform: scale(0.88);
            filter: brightness(0.75);
        }
    }
</style>
