<script>
    let forId;
    let className;
    export { forId as for };
    export { className as class };
    export let label;
    export let help = null;
    export let error = null;
    export let labelVariant = "default";
    export let spacing = "md";

    const variants = {
        default: "text-md text-gray-700",
        editorial: "text-lg font-extrabold uppercase italic text-orange-morning",
        metadata: "font-extrabold uppercase italic text-blue-skywave",
        "metadata-indented": "ml-3 font-extrabold uppercase italic text-blue-skywave",
        modal: "font-bold text-suspense-aurora",
    };

    const spacings = {
        none: "mb-0",
        sm: "mb-2",
        compact: "mb-3",
        md: "mb-4",
        lg: "mb-8",
        section: "mb-6",
    };

    $: classes = [spacings[spacing] ?? spacings.md, className];
    $: labelClasses = [
        "mb-1 block font-noto-sans",
        variants[labelVariant] ?? variants.default,
        error ? "text-red-crimson" : "",
    ];
</script>

<div class={classes}>
    {#if label}
        <div class:mb-1={$$slots.labelAside} class:flex={$$slots.labelAside} class:items-center={$$slots.labelAside} class:justify-between={$$slots.labelAside} class:gap-3={$$slots.labelAside}>
            <label for={forId} class={[labelClasses, $$slots.labelAside && "mb-0"]}>
                {label}
            </label>
            {#if $$slots.labelAside}
                <slot name="labelAside" />
            {/if}
        </div>
    {/if}
    <slot />
    {#if error}
        <div id={`${forId}-error`} class="mt-1 font-noto-sans text-sm text-red-crimson">
            {error}
        </div>
    {:else if help}
        <div id={`${forId}-help`} class="mt-1 font-noto-sans text-sm text-gray-400">
            {help}
        </div>
    {/if}
</div>
