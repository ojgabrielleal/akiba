import "./bootstrap";
import { createInertiaApp } from "@inertiajs/svelte";
import { mount } from "svelte";
import PageTransitionLoader from "@/lib/components/public/feedback/PageTransitionLoader.svelte";
import { loadGoogleAdsense } from "@/lib/utils/adsense";
import { startAutoplay } from "@/lib/stores";

if (!window.location.pathname.startsWith("/panel")) {
    startAutoplay();
}

function scheduleAdsenseLoad() {
    const start = () => {
        loadGoogleAdsense().catch((error) => {
            console.error("Google AdSense: erro ao carregar o script inicial.", error);
        });
    };

    if ("requestIdleCallback" in window) {
        window.requestIdleCallback(start, { timeout: 3000 });
    } else {
        setTimeout(start, 1500);
    }
}

if (document.readyState === "complete") {
    scheduleAdsenseLoad();
} else {
    window.addEventListener("load", scheduleAdsenseLoad, { once: true });
}

if ("serviceWorker" in navigator) {
    window.addEventListener("load", () => {
        navigator.serviceWorker.register("/service-worker.js").catch(() => {});
    });
}

createInertiaApp({
    progress: {
        color: "#0091ff",
    },
    resolve: (name) => {
        const pages = import.meta.glob("./pages/**/*.svelte");
        return pages[`./pages/${name}.svelte`]();
    },
    setup({ el, App, props, plugin }) {
        mount(App, { target: el, props });
        mount(PageTransitionLoader, { target: document.body });
    },
});
