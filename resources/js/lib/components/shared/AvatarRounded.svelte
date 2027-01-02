<script>
    import { resolvePlaceholderImage } from "@/lib/utils";

    export let src = null;
    export let alt = "";
    export let gender = null;
    export let size = "md";
    export let bordered = true;
    export let isTeamMember = false;
    export let loading = "lazy";
    export let imgClass = "";

    let className = "";
    export { className as class };

    const sizeClasses = {
        xs: "size-6",
        sm: "size-8",
        md: "size-10",
        lg: "size-12",
        xl: "size-16",
    };

    let imageFailed = false;
    $: if (src) imageFailed = false;

    $: resolvedSrc = imageFailed
        ? resolvePlaceholderImage(null, "avatar", gender)
        : resolvePlaceholderImage(src, "avatar", gender);

    $: resolvedSize = sizeClasses[size] || sizeClasses.md;
    $: borderClass = bordered ? "border-2 border-neutral-gray" : "";
    $: teamZoomClass = isTeamMember ? "scale-[1.6] origin-top" : "";
</script>

<span
    class={[
        "inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full bg-blue-ocean",
        resolvedSize,
        borderClass,
        className,
    ]
        .filter(Boolean)
        .join(" ")}
>
    <img
        src={resolvedSrc}
        {alt}
        {loading}
        on:error={() => {
            if (!imageFailed) imageFailed = true;
        }}
        class={["h-full w-full object-cover object-top", teamZoomClass, imgClass]
            .filter(Boolean)
            .join(" ")}
    />
</span>
