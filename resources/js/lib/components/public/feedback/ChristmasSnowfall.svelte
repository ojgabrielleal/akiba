<script>
    import { onMount } from "svelte";
    import { isChristmasSeason } from "@/lib/utils";

    let canvas;
    let active = isChristmasSeason();

    const MAX_DRIFT_HEIGHT = 22;
    const DRIFT_STEP = 12;

    onMount(() => {
        if (!active || !canvas) return;

        const mediaQuery = window.matchMedia("(prefers-reduced-motion: reduce)");
        if (mediaQuery.matches) {
            active = false;
            return;
        }

        let rafId = null;
        let width = 0;
        let height = 0;
        let dpr = 1;
        let ctx = null;
        let flakes = [];
        let drift = [];
        let paused = false;

        const createFlake = (randomY = false) => {
            const isCrystal = Math.random() < 0.28;
            return {
                x: Math.random() * width,
                y: randomY ? Math.random() * height : -10 - Math.random() * 40,
                radius: isCrystal ? 2.4 + Math.random() * 2.4 : 1.2 + Math.random() * 2.2,
                speedY: 0.45 + Math.random() * 0.95,
                driftSpeed: 0.008 + Math.random() * 0.016,
                driftAmp: 0.25 + Math.random() * 0.65,
                phase: Math.random() * Math.PI * 2,
                rotation: Math.random() * Math.PI * 2,
                rotationSpeed: (Math.random() - 0.5) * 0.02,
                opacity: 0.4 + Math.random() * 0.45,
                isCrystal,
            };
        };

        const initScene = () => {
            if (!canvas) return;
            dpr = Math.min(window.devicePixelRatio || 1, 2);
            width = window.innerWidth;
            height = window.innerHeight;

            canvas.width = Math.floor(width * dpr);
            canvas.height = Math.floor(height * dpr);
            canvas.style.width = `${width}px`;
            canvas.style.height = `${height}px`;

            ctx = canvas.getContext("2d");
            if (ctx) {
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            }

            const targetCount = Math.min(90, Math.max(36, Math.floor(width / 20)));
            flakes = Array.from({ length: targetCount }, () => createFlake(true));

            const cols = Math.ceil(width / DRIFT_STEP) + 2;
            const prevDrift = drift;
            drift = new Array(cols).fill(0);
            for (let i = 0; i < Math.min(cols, prevDrift.length); i++) {
                drift[i] = prevDrift[i];
            }
        };

        const accumulateSnow = (x, amount) => {
            const idx = Math.max(0, Math.min(drift.length - 1, Math.round(x / DRIFT_STEP)));
            drift[idx] = Math.min(MAX_DRIFT_HEIGHT, drift[idx] + amount);

            if (idx > 0) {
                drift[idx - 1] = Math.min(MAX_DRIFT_HEIGHT, drift[idx - 1] + amount * 0.55);
            }
            if (idx < drift.length - 1) {
                drift[idx + 1] = Math.min(MAX_DRIFT_HEIGHT, drift[idx + 1] + amount * 0.55);
            }
        };

        const smoothDrift = () => {
            for (let i = 1; i < drift.length - 1; i++) {
                drift[i] = drift[i] * 0.92 + (drift[i - 1] + drift[i + 1]) * 0.04;
            }
        };

        const drawCrystal = (flake) => {
            const r = flake.radius;
            ctx.save();
            ctx.translate(flake.x, flake.y);
            ctx.rotate(flake.rotation);
            ctx.strokeStyle = `rgba(255, 255, 255, ${flake.opacity})`;
            ctx.lineWidth = 1;
            ctx.lineCap = "round";

            ctx.beginPath();
            for (let i = 0; i < 3; i++) {
                const angle = (i * Math.PI) / 3;
                const dx = Math.cos(angle) * r;
                const dy = Math.sin(angle) * r;
                ctx.moveTo(-dx, -dy);
                ctx.lineTo(dx, dy);
            }
            ctx.stroke();
            ctx.restore();
        };

        const drawDrift = () => {
            if (!drift.length) return;

            let hasSnow = false;
            for (let i = 0; i < drift.length; i++) {
                if (drift[i] > 0.2) {
                    hasSnow = true;
                    break;
                }
            }
            if (!hasSnow) return;

            ctx.save();
            ctx.beginPath();
            ctx.moveTo(0, height);
            ctx.lineTo(0, height - drift[0]);

            for (let i = 1; i < drift.length; i++) {
                const prevX = (i - 1) * DRIFT_STEP;
                const prevY = height - drift[i - 1];
                const currX = i * DRIFT_STEP;
                const currY = height - drift[i];
                const midX = (prevX + currX) / 2;
                const midY = (prevY + currY) / 2;
                ctx.quadraticCurveTo(prevX, prevY, midX, midY);
            }

            ctx.lineTo(width, height - drift[drift.length - 1]);
            ctx.lineTo(width, height);
            ctx.closePath();

            const grad = ctx.createLinearGradient(0, height - MAX_DRIFT_HEIGHT, 0, height);
            grad.addColorStop(0, "rgba(255, 255, 255, 0.72)");
            grad.addColorStop(1, "rgba(235, 245, 255, 0.88)");
            ctx.fillStyle = grad;
            ctx.fill();
            ctx.restore();
        };

        let frame = 0;
        const tick = () => {
            if (!paused && ctx) {
                ctx.clearRect(0, 0, width, height);

                for (let i = 0; i < flakes.length; i++) {
                    const f = flakes[i];
                    f.phase += f.driftSpeed;
                    f.x += Math.sin(f.phase) * f.driftAmp;
                    f.y += f.speedY;
                    f.rotation += f.rotationSpeed;

                    if (f.x < -10) f.x = width + 10;
                    if (f.x > width + 10) f.x = -10;

                    const col = Math.max(0, Math.min(drift.length - 1, Math.round(f.x / DRIFT_STEP)));
                    const groundY = height - (drift[col] || 0);

                    if (f.y >= groundY) {
                        accumulateSnow(f.x, f.radius * 0.22);
                        flakes[i] = createFlake(false);
                        continue;
                    }

                    if (f.isCrystal) {
                        drawCrystal(f);
                    } else {
                        ctx.beginPath();
                        ctx.arc(f.x, f.y, f.radius, 0, Math.PI * 2);
                        ctx.fillStyle = `rgba(255, 255, 255, ${f.opacity})`;
                        ctx.fill();
                    }
                }

                frame += 1;
                if (frame % 20 === 0) {
                    smoothDrift();
                }

                drawDrift();
            }

            rafId = window.requestAnimationFrame(tick);
        };

        const handleResize = () => initScene();
        const handleVisibility = () => {
            paused = document.visibilityState !== "visible";
        };
        const handleMotionChange = (event) => {
            if (event.matches) {
                active = false;
                if (rafId) window.cancelAnimationFrame(rafId);
            }
        };

        initScene();
        rafId = window.requestAnimationFrame(tick);

        window.addEventListener("resize", handleResize);
        document.addEventListener("visibilitychange", handleVisibility);
        mediaQuery.addEventListener?.("change", handleMotionChange);

        return () => {
            if (rafId) window.cancelAnimationFrame(rafId);
            window.removeEventListener("resize", handleResize);
            document.removeEventListener("visibilitychange", handleVisibility);
            mediaQuery.removeEventListener?.("change", handleMotionChange);
        };
    });
</script>

{#if active}
    <canvas
        bind:this={canvas}
        class="pointer-events-none fixed inset-0 z-40 motion-reduce:hidden"
        aria-hidden="true"
    ></canvas>
{/if}
