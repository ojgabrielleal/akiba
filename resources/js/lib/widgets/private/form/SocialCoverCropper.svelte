<script>
    import { onDestroy } from "svelte";

    export let cover = null;
    export let error = null;

    const PRESETS = {
        feed: {
            key: "feed",
            label: "Feed (4:5)",
            width: 1080,
            height: 1350,
            ratio: 4 / 5,
            filename: "social-feed-cover.jpg",
        },
        story: {
            key: "story",
            label: "Stories (9:16)",
            width: 1080,
            height: 1920,
            ratio: 9 / 16,
            filename: "social-story-cover.jpg",
        },
    };

    let activePreset = "feed";
    let imageSrc = null;
    let objectUrl = null;
    let imageElement = null;
    let naturalWidth = 0;
    let naturalHeight = 0;
    let imageLoaded = false;
    let imageError = false;
    let stageWidth = 0;
    let stageHeight = 0;

    // nx, ny in [-1, 1] represent the crop box position within the available slack.
    // scale in [0.3, 1] represents the crop box size relative to the largest box that fits.
    let crops = {
        feed: { nx: 0, ny: 0, scale: 1 },
        story: { nx: 0, ny: 0, scale: 1 },
    };

    let dragging = false;
    let dragStartX = 0;
    let dragStartY = 0;
    let dragOriginNx = 0;
    let dragOriginNy = 0;

    $: currentPreset = PRESETS[activePreset];
    $: currentCrop = crops[activePreset];

    $: updateCoverSource(cover);

    function updateCoverSource(nextCover) {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }

        imageLoaded = false;
        imageError = false;
        naturalWidth = 0;
        naturalHeight = 0;
        resetAll();

        if (!nextCover) {
            imageSrc = null;
            return;
        }

        if (typeof nextCover === "string") {
            imageSrc = nextCover;
            return;
        }

        if (nextCover instanceof File || nextCover instanceof Blob) {
            objectUrl = URL.createObjectURL(nextCover);
            imageSrc = objectUrl;
            return;
        }

        imageSrc = null;
    }

    onDestroy(() => {
        if (objectUrl) {
            URL.revokeObjectURL(objectUrl);
        }
    });

    export function resetAll() {
        crops = {
            feed: { nx: 0, ny: 0, scale: 1 },
            story: { nx: 0, ny: 0, scale: 1 },
        };
    }

    function resetCurrent() {
        crops = {
            ...crops,
            [activePreset]: { nx: 0, ny: 0, scale: 1 },
        };
    }

    function handleImageLoad(event) {
        const img = event.currentTarget;
        naturalWidth = img.naturalWidth || 0;
        naturalHeight = img.naturalHeight || 0;
        imageLoaded = naturalWidth > 0 && naturalHeight > 0;
        imageError = !imageLoaded;
    }

    function handleImageError() {
        imageLoaded = false;
        imageError = true;
    }

    function clamp(value, min, max) {
        return Math.min(max, Math.max(min, value));
    }

    function computeBox(areaW, areaH, ratio, crop) {
        if (!areaW || !areaH || !ratio) {
            return { x: 0, y: 0, w: 0, h: 0, maxX: 0, maxY: 0 };
        }

        const areaRatio = areaW / areaH;
        const maxBoxW = areaRatio >= ratio ? areaH * ratio : areaW;
        const maxBoxH = areaRatio >= ratio ? areaH : areaW / ratio;

        const w = maxBoxW * crop.scale;
        const h = maxBoxH * crop.scale;
        const maxX = Math.max(0, areaW - w);
        const maxY = Math.max(0, areaH - h);
        const x = ((crop.nx + 1) / 2) * maxX;
        const y = ((crop.ny + 1) / 2) * maxY;

        return { x, y, w, h, maxX, maxY };
    }

    $: box = computeBox(stageWidth, stageHeight, currentPreset.ratio, currentCrop);

    $: boxStyle = imageLoaded && box.w > 0
        ? `left: ${box.x}px; top: ${box.y}px; width: ${box.w}px; height: ${box.h}px;`
        : "";

    function onPointerDown(event) {
        if (!imageLoaded || box.w <= 0) return;
        dragging = true;
        dragStartX = event.clientX;
        dragStartY = event.clientY;
        dragOriginNx = currentCrop.nx;
        dragOriginNy = currentCrop.ny;
        event.currentTarget.setPointerCapture?.(event.pointerId);
    }

    function onPointerMove(event) {
        if (!dragging) return;

        const dx = event.clientX - dragStartX;
        const dy = event.clientY - dragStartY;

        const nextNx = box.maxX > 0
            ? clamp(dragOriginNx + (dx / box.maxX) * 2, -1, 1)
            : 0;
        const nextNy = box.maxY > 0
            ? clamp(dragOriginNy + (dy / box.maxY) * 2, -1, 1)
            : 0;

        crops = {
            ...crops,
            [activePreset]: {
                ...currentCrop,
                nx: nextNx,
                ny: nextNy,
            },
        };
    }

    function onPointerUp(event) {
        if (!dragging) return;
        dragging = false;
        event.currentTarget.releasePointerCapture?.(event.pointerId);
    }

    function onScaleInput(event) {
        const scale = Number(event.currentTarget.value);
        crops = {
            ...crops,
            [activePreset]: {
                ...currentCrop,
                scale,
            },
        };
    }

    async function renderPresetFile(presetKey) {
        if (!imageLoaded || !imageElement) return null;

        const preset = PRESETS[presetKey];
        const crop = crops[presetKey];
        const sourceBox = computeBox(naturalWidth, naturalHeight, preset.ratio, crop);

        const canvas = document.createElement("canvas");
        canvas.width = preset.width;
        canvas.height = preset.height;

        const ctx = canvas.getContext("2d");
        if (!ctx) return null;

        ctx.fillStyle = "#000014";
        ctx.fillRect(0, 0, preset.width, preset.height);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(
            imageElement,
            sourceBox.x,
            sourceBox.y,
            sourceBox.w,
            sourceBox.h,
            0,
            0,
            preset.width,
            preset.height,
        );

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.92));
        if (!blob) return null;

        return new File([blob], preset.filename, { type: "image/jpeg" });
    }

    export async function exportCrops() {
        if (!imageLoaded || !imageElement) {
            return { feed: null, story: null };
        }

        const [feed, story] = await Promise.all([
            renderPresetFile("feed"),
            renderPresetFile("story"),
        ]);

        return { feed, story };
    }
</script>

<div class="rounded-lg border border-blue-marinho/15 bg-white p-3" class:border-red-crimson={error}>
    {#if !imageSrc}
        <p class="py-4 text-center font-noto-sans text-sm text-gray-500">
            Selecione uma imagem de capa no formulário para ajustar o enquadramento do Feed e dos Stories.
        </p>
    {:else}
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div class="inline-flex rounded-md bg-blue-marinho/5 p-1">
                {#each Object.values(PRESETS) as preset}
                    <button
                        type="button"
                        class="cursor-pointer rounded px-3 py-1.5 font-noto-sans text-xs font-bold transition-colors {activePreset === preset.key
                            ? 'bg-orange-citric text-blue-night shadow-xs'
                            : 'text-blue-marinho/70 hover:text-blue-marinho'}"
                        on:click={() => (activePreset = preset.key)}
                    >
                        {preset.label}
                    </button>
                {/each}
            </div>

            <button
                type="button"
                class="cursor-pointer font-noto-sans text-xs font-bold text-orange-citric hover:underline"
                on:click={resetCurrent}
            >
                Centralizar
            </button>
        </div>

        <div class="flex flex-col items-center">
            <div
                bind:clientWidth={stageWidth}
                bind:clientHeight={stageHeight}
                class="relative inline-block max-w-full overflow-hidden rounded-lg border border-blue-marinho/20 bg-blue-night select-none"
            >
                <img
                    bind:this={imageElement}
                    src={imageSrc}
                    alt="Prévia da capa para recorte"
                    crossorigin="anonymous"
                    draggable="false"
                    class="block h-auto max-h-[380px] w-auto max-w-full"
                    on:load={handleImageLoad}
                    on:error={handleImageError}
                />

                {#if imageLoaded && box.w > 0}
                    <div
                        class="absolute touch-none border-2 border-orange-citric shadow-[0_0_0_9999px_rgba(0,0,20,0.55)] {dragging ? 'cursor-grabbing' : 'cursor-move'}"
                        style={boxStyle}
                        role="application"
                        aria-label={`Área de recorte para ${currentPreset.label}. Arraste para escolher a região da imagem.`}
                        on:pointerdown={onPointerDown}
                        on:pointermove={onPointerMove}
                        on:pointerup={onPointerUp}
                        on:pointercancel={onPointerUp}
                    >
                        <div class="pointer-events-none grid h-full w-full grid-cols-3 grid-rows-3">
                            <div class="border-r border-b border-white/30"></div>
                            <div class="border-r border-b border-white/30"></div>
                            <div class="border-b border-white/30"></div>
                            <div class="border-r border-b border-white/30"></div>
                            <div class="border-r border-b border-white/30"></div>
                            <div class="border-b border-white/30"></div>
                            <div class="border-r border-white/30"></div>
                            <div class="border-r border-white/30"></div>
                            <div></div>
                        </div>
                    </div>
                {/if}

                {#if imageError}
                    <div class="absolute inset-0 flex items-center justify-center p-3 text-center text-xs text-white/80">
                        Não foi possível carregar a imagem de capa para recorte.
                    </div>
                {/if}
            </div>

            {#if imageLoaded}
                <div class="mt-3 flex w-full max-w-xs items-center gap-3">
                    <label for="social-crop-scale" class="shrink-0 font-noto-sans text-xs font-bold text-gray-600">
                        Área
                    </label>
                    <input
                        id="social-crop-scale"
                        type="range"
                        min="0.3"
                        max="1"
                        step="0.02"
                        value={currentCrop.scale}
                        on:input={onScaleInput}
                        class="h-1.5 w-full cursor-pointer accent-orange-citric"
                    />
                    <span class="w-10 shrink-0 text-right font-noto-sans text-xs font-bold text-gray-500">
                        {Math.round(currentCrop.scale * 100)}%
                    </span>
                </div>
            {/if}
        </div>
    {/if}
</div>
