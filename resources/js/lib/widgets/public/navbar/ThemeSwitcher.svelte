<script>
    import { onMount } from "svelte";
    import { fade } from "svelte/transition";
    import { publicAnimations } from "@/lib/constants";

    export let themes = [];
    export let selectedTheme = "akiba";
    export let size = "sm";
    export let variant = "dropdown";
    export let onSelect = () => {};

    let className = "";
    export { className as class };

    let open = false;
    let wrapperEl;

    $: currentTheme = themes.find((item) => item.name === selectedTheme) ?? themes[0] ?? null;

    const sizes = {
        sm: {
            button: "size-9",
            icon: "size-5",
        },
        md: {
            button: "size-10",
            icon: "size-6",
        },
    };

    $: selectedSize = sizes[size] ?? sizes.sm;

    const toggleOpen = () => {
        open = !open;
    };

    const selectTheme = (theme) => {
        onSelect(theme.name);
        open = false;
    };

    onMount(() => {
        const handleClickOutside = (event) => {
            if (open && wrapperEl && !wrapperEl.contains(event.target)) {
                open = false;
            }
        };

        const handleKeydown = (event) => {
            if (open && event.key === "Escape") {
                open = false;
            }
        };

        document.addEventListener("click", handleClickOutside);
        document.addEventListener("keydown", handleKeydown);

        return () => {
            document.removeEventListener("click", handleClickOutside);
            document.removeEventListener("keydown", handleKeydown);
        };
    });
</script>

{#if variant === "pill"}
    <div class={["theme-switcher-pill flex shrink-0 items-center -space-x-0.5 rounded-full p-0.5 h-7", className]} aria-label="Selecionar tema">
        {#each themes as item}
            <button
                type="button"
                aria-label={item.label}
                aria-pressed={selectedTheme === item.name}
                class="theme-switcher-pill-button flex size-6 cursor-pointer items-center justify-center rounded-full transition duration-200 ease-out hover:scale-110 active:scale-95 motion-reduce:transform-none motion-reduce:transition-none"
                class:theme-switcher-pill-button-selected={selectedTheme === item.name && item.name !== "akiba"}
                class:theme-switcher-pill-button-night-selected={selectedTheme === item.name && item.name === "night"}
                on:click={() => selectTheme(item)}
            >
                <img
                    src={item.icon}
                    alt=""
                    aria-hidden="true"
                    class="theme-switcher-pill-icon size-3.5"
                    class:theme-switcher-pill-icon-selected={selectedTheme === item.name && item.name !== "akiba"}
                    class:theme-switcher-pill-icon-night-selected={selectedTheme === item.name && item.name === "night"}
                />
            </button>
        {/each}
    </div>
{:else}
<div bind:this={wrapperEl} class={["relative shrink-0", className]}>
    <button
        type="button"
        aria-label="Selecionar tema"
        aria-expanded={open}
        aria-haspopup="menu"
        on:click={toggleOpen}
        class={[
            "flex cursor-pointer items-center justify-center rounded-full bg-transparent text-neutral-gray transition hover:text-orange-citric hover:brightness-110 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
            selectedSize.button,
            publicAnimations.iconButtonInteractive,
        ]}
    >
        {#if currentTheme?.icon}
            <img
                src={currentTheme.icon}
                alt=""
                aria-hidden="true"
                class={[selectedSize.icon, "theme-switcher-icon-active shrink-0"]}
            />
        {/if}
    </button>

    {#if open}
        <div
            role="menu"
            transition:fade={{ duration: 120 }}
            class="absolute right-0 top-11 z-[70] min-w-40 overflow-hidden rounded-xl border border-white/15 bg-blue-night p-1.5 shadow-[0_14px_32px_rgba(0,0,0,0.45)]"
        >
            {#each themes as item}
                {@const isSelected = selectedTheme === item.name}
                <button
                    type="button"
                    role="menuitemradio"
                    aria-checked={isSelected}
                    on:click={() => selectTheme(item)}
                    class={[
                        "flex w-full cursor-pointer items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-left text-xs font-bold transition",
                        isSelected
                            ? "bg-white/10 text-orange-morning"
                            : "text-suspense-aurora/85 hover:bg-orange-citric hover:text-blue-night",
                    ]}
                >
                    <span class="flex items-center gap-2">
                        <img
                            src={item.icon}
                            alt=""
                            aria-hidden="true"
                            class={["size-4 shrink-0", isSelected ? "theme-switcher-icon-active" : "theme-switcher-icon-default"]}
                        />
                        <span>{item.label || item.name}</span>
                    </span>
                    {#if isSelected}
                        <span class="h-1.5 w-1.5 rounded-full bg-orange-morning" aria-hidden="true"></span>
                    {/if}
                </button>
            {/each}
        </div>
    {/if}
</div>
{/if}

<style>
    .theme-switcher-pill {
        background-color: #0091ff;
    }

    .theme-switcher-pill-button {
        background-color: transparent;
    }

    .theme-switcher-pill-button-selected {
        background-color: #fffaf3;
    }

    .theme-switcher-pill-button-night-selected {
        background-color: #000014;
    }

    .theme-switcher-pill-icon {
        filter: invert(93%) sepia(32%) saturate(268%) hue-rotate(331deg) brightness(115%) contrast(104%);
    }

    .theme-switcher-pill-icon-selected {
        filter: invert(8%) sepia(27%) saturate(5191%) hue-rotate(227deg) brightness(96%) contrast(124%);
    }

    .theme-switcher-pill-icon-night-selected {
        filter: invert(93%) sepia(32%) saturate(268%) hue-rotate(331deg) brightness(115%) contrast(104%);
    }

    .theme-switcher-trigger-icon,
    .theme-switcher-icon-default {
        filter: invert(75%) sepia(6%) saturate(300%) hue-rotate(180deg) brightness(95%) contrast(90%);
    }

    .theme-switcher-icon-active {
        filter: invert(63%) sepia(83%) saturate(1856%) hue-rotate(359deg) brightness(102%) contrast(106%);
    }
</style>
