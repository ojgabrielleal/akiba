<script>
    import { onMount } from "svelte";
    import { usePoll } from "@inertiajs/svelte";
    import { FlashToaster } from "@/lib/components/private";
    import { pauseAudio } from "@/lib/stores";
    import { Navbar, StreamMetricsGrid } from "@/lib/widgets/private";

    // Polling for updates in audience, audience history, song requests and stream status every 60 seconds
    usePoll(60 * 1000, {
        only: ["songRequests", "audience", "audienceHistory", "stream"],
    });

    // Set background color on mount
    onMount(() => {
        document.documentElement.style.backgroundColor = "var(--color-blue-marinho)";
        document.body.style.backgroundColor = "var(--color-blue-marinho)";
        pauseAudio();
    });
</script>

<FlashToaster />
<header class="mb-8 lg:mb-20 pt-5 lg:pt-10">
    <Navbar />
</header>
<main class="min-w-0 w-full max-w-full overflow-x-clip">
    <slot />
</main>
<footer>
    <div class="h-20"></div>
    <div class="w-full fixed bottom-0 z-[190]">
        <StreamMetricsGrid />
    </div>
</footer>
