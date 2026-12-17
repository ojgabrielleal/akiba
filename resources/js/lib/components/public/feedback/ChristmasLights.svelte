<script>
    import { isChristmasSeason } from "@/lib/utils";

    const active = isChristmasSeason();

    const palette = [
        { color: "#ff4d5a", glow: "rgba(255, 77, 90, 0.85)", delay: "0s", duration: "2.2s" },
        { color: "#ffd166", glow: "rgba(255, 209, 102, 0.9)", delay: "0.45s", duration: "2.6s" },
        { color: "#38bdf8", glow: "rgba(56, 189, 248, 0.88)", delay: "0.9s", duration: "2.1s" },
        { color: "#34d399", glow: "rgba(52, 211, 153, 0.85)", delay: "1.35s", duration: "2.5s" },
        { color: "#ff9f1c", glow: "rgba(255, 159, 28, 0.88)", delay: "0.7s", duration: "2.9s" },
    ];

    // 6 graceful festoon arches across 100% width (viewBox 0 0 1200 32)
    const archCount = 6;
    const archWidth = 1200 / archCount;
    const wirePath = Array.from({ length: archCount }, (_, i) => {
        const x0 = i * archWidth;
        const cx = x0 + archWidth / 2;
        const x1 = x0 + archWidth;
        return `${i === 0 ? `M ${x0} 2` : ""} Q ${cx} 22 ${x1} 2`;
    }).join(" ");

    // Place 4 bulbs per arch along the exact quadratic Bezier curve
    const bulbs = [];
    for (let arch = 0; arch < archCount; arch++) {
        const x0 = arch * archWidth;
        const cx = x0 + archWidth / 2;
        const x1 = x0 + archWidth;
        const ts = [0.2, 0.4, 0.6, 0.8];

        ts.forEach((t, idx) => {
            const mt = 1 - t;
            const x = mt * mt * x0 + 2 * mt * t * cx + t * t * x1;
            const y = mt * mt * 2 + 2 * mt * t * 22 + t * t * 2;
            const style = palette[(arch * ts.length + idx) % palette.length];
            const tilt = Math.round((t - 0.5) * -18);

            bulbs.push({
                leftPct: (x / 1200) * 100,
                topPx: y,
                tilt,
                ...style,
            });
        });
    }
</script>

{#if active}
    <div
        class="pointer-events-none absolute inset-x-0 top-0 z-40 h-9 w-full select-none overflow-visible"
        aria-hidden="true"
    >
        <svg
            class="h-8 w-full"
            viewBox="0 0 1200 32"
            preserveAspectRatio="none"
        >
            <path
                d={wirePath}
                fill="none"
                stroke="rgba(180, 200, 230, 0.35)"
                stroke-width="1.6"
                stroke-linecap="round"
            />
        </svg>

        {#each bulbs as bulb, i}
            <span
                class="christmas-hanger absolute flex flex-col items-center {i % 2 === 1 ? 'hidden sm:flex' : 'flex'}"
                style="
                    left: {bulb.leftPct}%;
                    top: {bulb.topPx - 1}px;
                    transform: translateX(-50%) rotate({bulb.tilt}deg);
                "
            >
                <span class="h-1.5 w-1 rounded-t-sm bg-slate-600"></span>
                <span
                    class="christmas-bulb h-3 w-2 rounded-b-full rounded-t-[40%] motion-reduce:animate-none"
                    style="
                        --bulb-color: {bulb.color};
                        --bulb-glow: {bulb.glow};
                        animation-delay: {bulb.delay};
                        animation-duration: {bulb.duration};
                    "
                ></span>
            </span>
        {/each}
    </div>
{/if}

<style>
    .christmas-bulb {
        background: radial-gradient(circle at 35% 30%, #ffffff 0%, var(--bulb-color) 52%, var(--bulb-color) 100%);
        box-shadow:
            0 0 6px 1px var(--bulb-glow),
            0 2px 14px 3px var(--bulb-glow);
        animation-name: christmas-twinkle;
        animation-timing-function: ease-in-out;
        animation-iteration-count: infinite;
    }

    @keyframes christmas-twinkle {
        0%, 100% {
            opacity: 1;
            transform: scale(1);
            filter: brightness(1.15);
        }
        50% {
            opacity: 0.45;
            transform: scale(0.9);
            filter: brightness(0.75);
        }
    }
</style>
