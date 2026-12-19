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
            aspectClass: "aspect-[4/5] w-52 sm:w-56",
            filename: "social-feed-cover.jpg",
        },
        story: {
            key: "story",
            label: "Stories (9:16)",
            width: 1080,
            height: 1920,
            aspectClass: "aspect-[9/16] w-40 sm:w-44",
            filename: "social-story-cover.jpg",
        },
    };

    let activePreset = "feed";
    let imageSrc = null;
    let objectUrl = null;
    let imageElement = null;
    let frameElement = null;
    let naturalWidth = 0;
    let naturalHeight = 0;
    let imageLoaded = false;
    let imageError = false;
    let frameWidth = 0;
    let frameHeight = 0;

    let crops = {
        feed: { nx: 0, ny: 0, zoom: 1 },
        story: { nx: 0, ny: 0, zoom: 1 },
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
            feed: { nx: 0, ny: 0, zoom: 1 },
            story: { nx: 0, ny: 0, zoom: 1 },
        };
    }

    function resetCurrent() {
        crops = {
            ...crops,
            [activePreset]: { nx: 0, ny: 0, zoom: 1 },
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

    function computeMetrics(fW, fH, natW, natH, zoom) {
        if (!fW || !fH || !natW || !natH) {
            return { dispW: 0, dispH: 0, maxOffsetX: 0, maxOffsetY: 0 };
        }

        const baseScale = Math.max(fW / natW, fH / natH);
        const dispW = natW * baseScale * zoom;
        const dispH = natH * baseScale * zoom;
        const maxOffsetX = Math.max(0, (dispW - fW) / 2);
        const maxOffsetY = Math.max(0, (dispH - fH) / 2);

        return { dispW, dispH, maxOffsetX, maxOffsetY };
    }

    $: metrics = computeMetrics(
        frameWidth,
        frameHeight,
        naturalWidth,
        naturalHeight,
        currentCrop.zoom,
    );

    $: imageStyle = imageLoaded && metrics.dispW > 0
        ? `width: ${metrics.dispW}px; height: ${metrics.dispH}px; transform: translate(-50%, -50%) translate(${currentCrop.nx * metrics.maxOffsetX}px, ${currentCrop.ny * metrics.maxOffsetY}px);`
        : "";

    function onPointerDown(event) {
        if (!imageLoaded) return;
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

        const nextNx = metrics.maxOffsetX > 0
            ? clamp(dragOriginNx + dx / metrics.maxOffsetX, -1, 1)
            : 0;
        const nextNy = metrics.maxOffsetY > 0
            ? clamp(dragOriginNy + dy / metrics.maxOffsetY, -1, 1)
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

    function onZoomInput(event) {
        const zoom = Number(event.currentTarget.value);
        crops = {
            ...crops,
            [activePreset]: {
                ...currentCrop,
                zoom,
            },
        };
    }

    async function renderPresetFile(presetKey) {
        if (!imageLoaded || !imageElement) return null;

        const preset = PRESETS[presetKey];
        const crop = crops[presetKey];
        const canvas = document.createElement("canvas");
        canvas.width = preset.width;
        canvas.height = preset.height;

        const ctx = canvas.getContext("2d");
        if (!ctx) return null;

        const baseScale = Math.max(
            preset.width / naturalWidth,
            preset.height / naturalHeight,
        );
        const drawW = naturalWidth * baseScale * crop.zoom;
        const drawH = naturalHeight * baseScale * crop.zoom;
        const maxOffsetX = Math.max(0, (drawW - preset.width) / 2);
        const maxOffsetY = Math.max(0, (drawH - preset.height) / 2);
        const drawX = (preset.width - drawW) / 2 + crop.nx * maxOffsetX;
        const drawY = (preset.height - drawH) / 2 + crop.ny * maxOffsetY;

        ctx.fillStyle = "#000014";
        ctx.fillRect(0, 0, preset.width, preset.height);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = "high";
        ctx.drawImage(imageElement, drawX, drawY, drawW, drawH);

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
                bind:this={frameElement}
                bind:clientWidth={frameWidth}
                bind:clientHeight={frameHeight}
                class="relative overflow-hidden rounded-lg border border-blue-marinho/20 bg-blue-night select-none touch-none {currentPreset.aspectClass} {dragging ? 'cursor-grabbing' : 'cursor-grab'}"
                role="application"
                aria-label={`Recorte para ${currentPreset.label}. Arraste para ajustar a posição da imagem.`}
                on:pointerdown={onPointerDown}
                on:pointermove={onPointerMove}
                on:pointerup={onPointerUp}
                on:pointercancel={onPointerUp}
            >
                <img
                    bind:this={imageElement}
                    src={imageSrc}
                    alt="Prévia da capa para recorte"
                    crossorigin="anonymous"
                    draggable="false"
                    class="pointer-events-none absolute top-1/2 left-1/2 max-w-none"
                    style={imageStyle}
                    on:load={handleImageLoad}
                    on:error={handleImageError}
                />

                {#if imageLoaded}
                    <div class="pointer-events-none absolute inset-0 grid grid-cols-3 grid-rows-3">
                        <div class="border-r border-b border-white/20"></div>
                        <div class="border-r border-b border-white/20"></div>
                        <div class="border-b border-white/20"></div>
                        <div class="border-r border-b border-white/20"></div>
                        <div class="border-r border-b border-white/20"></div>
                        <div class="border-b border-white/20"></div>
                        <div class="border-r border-white/20"></div>
                        <div class="border-r border-white/20"></div>
                        <div></div>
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
                    <label for="social-crop-zoom" class="shrink-0 font-noto-sans text-xs font-bold text-gray-600">
                        Zoom
                    </label>
                    <input
                        id="social-crop-zoom"
                        type="range"
                        min="1"
                        max="3"
                        step="0.05"
                        value={currentCrop.zoom}
                        on:input={onZoomInput}
                        class="h-1.5 w-full cursor-pointer accent-orange-citric"
                    />
                    <span class="w-10 shrink-0 text-right font-noto-sans text-xs font-bold text-gray-500">
                        {Math.round(currentCrop.zoom * 100)}%
                    </span>
                </div>
            {/if}
        </div>
    {/if}
</div>
