<script>
    import { onMount } from "svelte";
    import { isChristmasSeason } from "@/lib/utils";

    let canvas;
    let active = isChristmasSeason();

    const MAX_DRIFT_HEIGHT = 14;
    const MAX_SURFACE_DRIFT = 8;
    const MAX_SECTION_DRIFT = 4;
    const DRIFT_STEP = 12;
    const SURFACE_CONFIGS = [
        { selector: ".cookie-notice", maxHeight: MAX_SURFACE_DRIFT, inset: 10, seed: true },
        { selector: ".push-prompt", maxHeight: MAX_SURFACE_DRIFT, inset: 10, seed: true },
        { selector: ".public-section-heading-line", maxHeight: MAX_SECTION_DRIFT, inset: 2, seed: false },
    ];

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
        let baseOffset = 0;
        const surfaceDrifts = new WeakMap();

        const measurePlayerBarOffset = () => {
            const bar = document.querySelector(".public-player-bar");
            if (!bar) return 0;
            const rect = bar.getBoundingClientRect();
            if (rect.height <= 0 || rect.top >= height) return 0;
            return Math.max(0, Math.min(height * 0.35, height - rect.top));
        };

        const measureSurfaces = () => {
            const surfaces = [];

            SURFACE_CONFIGS.forEach(({ selector, maxHeight, inset, seed }) => {
                const elements = document.querySelectorAll(selector);
                elements.forEach((el) => {
                    const rect = el.getBoundingClientRect();
                    if (rect.width <= 20 || rect.top >= height || rect.bottom <= 0) {
                        return;
                    }

                    const left = Math.max(0, rect.left + inset);
                    const right = Math.min(width, rect.right - inset);
                    const span = right - left;
                    if (span <= 16) return;

                    const cols = Math.max(4, Math.ceil(span / DRIFT_STEP) + 1);
                    let arr = surfaceDrifts.get(el);
                    if (!arr || arr.length !== cols) {
                        arr = Array.from({ length: cols }, (_, i) => {
                            if (!seed) return 0;
                            const t = i / (cols - 1);
                            const taper = Math.sin(t * Math.PI);
                            return Math.max(1.5, (4.0 + Math.sin(i * 0.6) * 0.9) * (0.45 + 0.55 * taper));
                        });
                        surfaceDrifts.set(el, arr);
                    }

                    surfaces.push({
                        left,
                        right,
                        top: rect.top,
                        span,
                        cols,
                        maxHeight,
                        drift: arr,
                    });
                });
            });

            return surfaces;
        };

        const drawSurfaceDrift = (surface) => {
            const { left, top, span, cols, maxHeight, drift: arr } = surface;
            let hasSnow = false;
            for (let i = 0; i < cols; i++) {
                if (arr[i] > 0.15) {
                    hasSnow = true;
                    break;
                }
            }
            if (!hasSnow) return;

            const step = span / (cols - 1);

            ctx.save();
            ctx.beginPath();
            ctx.moveTo(left, top + 1);
            ctx.lineTo(left, top - arr[0] * 0.4);

            for (let i = 1; i < cols; i++) {
                const prevX = left + (i - 1) * step;
                const prevY = top - arr[i - 1];
                const currX = left + i * step;
                const currY = top - arr[i];
                const midX = (prevX + currX) / 2;
                const midY = (prevY + currY) / 2;
                ctx.quadraticCurveTo(prevX, prevY, midX, midY);
            }

            ctx.lineTo(left + span, top - arr[cols - 1] * 0.4);
            ctx.lineTo(left + span, top + 1);
            ctx.closePath();

            const grad = ctx.createLinearGradient(0, top - maxHeight, 0, top + 1);
            grad.addColorStop(0, "rgba(255, 255, 255, 0.92)");
            grad.addColorStop(1, "rgba(218, 238, 255, 0.95)");
            ctx.fillStyle = grad;
            ctx.fill();
            ctx.restore();
        };

        const createFlake = (randomY = false) => {
            const roll = Math.random();
            // 3 depth layers: back (small/slow), mid (medium), front (larger/detailed/glowing)
            const layer = roll < 0.45 ? 0 : roll < 0.82 ? 1 : 2;
            const isCrystal = layer === 2 ? Math.random() < 0.6 : layer === 1 ? Math.random() < 0.38 : false;

            const radius =
                layer === 0
                    ? 1.0 + Math.random() * 1.1
                    : layer === 1
                        ? (isCrystal ? 3.0 + Math.random() * 2.0 : 1.8 + Math.random() * 1.5)
                        : (isCrystal ? 4.8 + Math.random() * 3.0 : 3.0 + Math.random() * 2.2);

            const speedY =
                layer === 0
                    ? 0.35 + Math.random() * 0.45
                    : layer === 1
                        ? 0.65 + Math.random() * 0.65
                        : 1.05 + Math.random() * 0.85;

            const opacity =
                layer === 0
                    ? 0.24 + Math.random() * 0.22
                    : layer === 1
                        ? 0.48 + Math.random() * 0.28
                        : 0.72 + Math.random() * 0.24;

            return {
                layer,
                x: Math.random() * width,
                y: randomY ? Math.random() * height : -14 - Math.random() * 50,
                radius,
                speedY,
                driftSpeed: 0.006 + Math.random() * 0.015,
                driftAmp: (layer + 1) * (0.18 + Math.random() * 0.28),
                phase: Math.random() * Math.PI * 2,
                rotation: Math.random() * Math.PI * 2,
                rotationSpeed: (Math.random() - 0.5) * (layer === 2 ? 0.025 : 0.016),
                opacity,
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

            const targetCount = Math.min(115, Math.max(48, Math.floor(width / 15)));
            flakes = Array.from({ length: targetCount }, () => createFlake(true));

            const cols = Math.ceil(width / DRIFT_STEP) + 2;
            const prevDrift = drift;
            drift = new Array(cols).fill(0);
            for (let i = 0; i < cols; i++) {
                if (i < prevDrift.length && prevDrift[i] > 0) {
                    drift[i] = prevDrift[i];
                } else {
                    // Subtle initial snow bank so accumulation is visible right away
                    const wave =
                        Math.sin(i * 0.22) * 1.4 +
                        Math.cos(i * 0.09) * 1.1;
                    drift[i] = Math.max(2, 4.5 + wave);
                }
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

            if (flake.layer === 2) {
                ctx.shadowColor = "rgba(186, 230, 255, 0.7)";
                ctx.shadowBlur = 6;
            }

            ctx.strokeStyle = `rgba(236, 248, 255, ${flake.opacity})`;
            ctx.lineWidth = flake.layer === 2 ? 1.25 : 1;
            ctx.lineCap = "round";

            ctx.beginPath();
            for (let i = 0; i < 6; i++) {
                const angle = (i * Math.PI) / 3;
                const cos = Math.cos(angle);
                const sin = Math.sin(angle);
                ctx.moveTo(0, 0);
                ctx.lineTo(cos * r, sin * r);

                if (r >= 4.2) {
                    const branchStart = r * 0.58;
                    const branchLen = r * 0.28;
                    const bx = cos * branchStart;
                    const by = sin * branchStart;
                    const a1 = angle + Math.PI / 4;
                    const a2 = angle - Math.PI / 4;
                    ctx.moveTo(bx, by);
                    ctx.lineTo(bx + Math.cos(a1) * branchLen, by + Math.sin(a1) * branchLen);
                    ctx.moveTo(bx, by);
                    ctx.lineTo(bx + Math.cos(a2) * branchLen, by + Math.sin(a2) * branchLen);
                }
            }
            ctx.stroke();
            ctx.restore();
        };

        const drawSoftFlake = (flake) => {
            if (flake.layer === 2) {
                const grad = ctx.createRadialGradient(
                    flake.x,
                    flake.y,
                    0,
                    flake.x,
                    flake.y,
                    flake.radius * 1.6
                );
                grad.addColorStop(0, `rgba(255, 255, 255, ${flake.opacity})`);
                grad.addColorStop(0.55, `rgba(220, 242, 255, ${flake.opacity * 0.55})`);
                grad.addColorStop(1, "rgba(220, 242, 255, 0)");

                ctx.beginPath();
                ctx.arc(flake.x, flake.y, flake.radius * 1.6, 0, Math.PI * 2);
                ctx.fillStyle = grad;
                ctx.fill();
                return;
            }

            ctx.beginPath();
            ctx.arc(flake.x, flake.y, flake.radius, 0, Math.PI * 2);
            ctx.fillStyle = `rgba(240, 249, 255, ${flake.opacity})`;
            ctx.fill();
        };

        const drawDrift = (baseY) => {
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
            ctx.moveTo(0, baseY);
            ctx.lineTo(0, baseY - drift[0]);

            for (let i = 1; i < drift.length; i++) {
                const prevX = (i - 1) * DRIFT_STEP;
                const prevY = baseY - drift[i - 1];
                const currX = i * DRIFT_STEP;
                const currY = baseY - drift[i];
                const midX = (prevX + currX) / 2;
                const midY = (prevY + currY) / 2;
                ctx.quadraticCurveTo(prevX, prevY, midX, midY);
            }

            ctx.lineTo(width, baseY - drift[drift.length - 1]);
            ctx.lineTo(width, baseY);
            ctx.closePath();

            const grad = ctx.createLinearGradient(0, baseY - MAX_DRIFT_HEIGHT, 0, baseY);
            grad.addColorStop(0, "rgba(255, 255, 255, 0.85)");
            grad.addColorStop(0.45, "rgba(232, 245, 255, 0.92)");
            grad.addColorStop(1, "rgba(206, 232, 255, 0.96)");
            ctx.fillStyle = grad;
            ctx.fill();

            ctx.strokeStyle = "rgba(255, 255, 255, 0.95)";
            ctx.lineWidth = 1.5;
            ctx.stroke();
            ctx.restore();
        };

        let frame = 0;
        const tick = () => {
            if (!paused && ctx) {
                ctx.clearRect(0, 0, width, height);

                const targetOffset = measurePlayerBarOffset();
                baseOffset += (targetOffset - baseOffset) * 0.25;
                if (Math.abs(targetOffset - baseOffset) < 0.5) {
                    baseOffset = targetOffset;
                }
                const baseY = height - baseOffset;
                const surfaces = measureSurfaces();

                for (let i = 0; i < flakes.length; i++) {
                    const f = flakes[i];
                    f.phase += f.driftSpeed;
                    f.x += Math.sin(f.phase) * f.driftAmp;
                    f.y += f.speedY;
                    f.rotation += f.rotationSpeed;

                    if (f.x < -14) f.x = width + 14;
                    if (f.x > width + 14) f.x = -14;

                    let landedOnSurface = false;
                    for (let s = 0; s < surfaces.length; s++) {
                        const surface = surfaces[s];
                        if (f.x >= surface.left && f.x <= surface.right) {
                            const rel = (f.x - surface.left) / surface.span;
                            const idx = Math.max(0, Math.min(surface.cols - 1, Math.round(rel * (surface.cols - 1))));
                            const surfaceGroundY = surface.top - surface.drift[idx];
                            if (f.y >= surfaceGroundY && f.y <= surface.top + 6) {
                                const inc = f.radius * 0.28;
                                surface.drift[idx] = Math.min(surface.maxHeight, surface.drift[idx] + inc);
                                if (idx > 0) surface.drift[idx - 1] = Math.min(surface.maxHeight, surface.drift[idx - 1] + inc * 0.5);
                                if (idx < surface.cols - 1) surface.drift[idx + 1] = Math.min(surface.maxHeight, surface.drift[idx + 1] + inc * 0.5);
                                flakes[i] = createFlake(false);
                                landedOnSurface = true;
                                break;
                            }
                        }
                    }
                    if (landedOnSurface) continue;

                    const col = Math.max(0, Math.min(drift.length - 1, Math.round(f.x / DRIFT_STEP)));
                    const groundY = baseY - (drift[col] || 0);

                    if (f.y >= groundY) {
                        accumulateSnow(f.x, f.radius * 0.18);
                        flakes[i] = createFlake(false);
                        continue;
                    }

                    if (f.isCrystal) {
                        drawCrystal(f);
                    } else {
                        drawSoftFlake(f);
                    }
                }

                frame += 1;
                if (frame % 20 === 0) {
                    smoothDrift();
                }

                for (let s = 0; s < surfaces.length; s++) {
                    drawSurfaceDrift(surfaces[s]);
                }
                drawDrift(baseY);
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
        class="pointer-events-none fixed inset-0 z-[185] motion-reduce:hidden"
        aria-hidden="true"
    ></canvas>
{/if}
