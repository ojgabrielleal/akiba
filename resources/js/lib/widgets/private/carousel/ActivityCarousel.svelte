<script>
    import { router } from "@inertiajs/svelte";

    import { Carousel, EmptyState, IconButton, Offcanvas, Section, Tooltip } from "@/lib/components/private/";
    import { ActivityForm } from "@/lib/widgets/private";
    import { activityPermissions, resolvePlaceholderImage } from "@/lib/utils";

    export let title;
    export let variant = null;
    export let activities = null;
    export let user = null;

    const can = activityPermissions();
    let offcanvasRef;
    let activitySelected = null;

    $: offcanvasTitle = activitySelected ? `Atualizar ${activitySelected.title}` : "Criar atividade / aviso";

    let actions = [
        {
            title: "Criar aviso / atividade",
            icon: "/svg/plus.svg",
            permission: can.create && variant === "administration",
            onClick: () => {
                activitySelected = null;
                offcanvasRef.open();
            },
        },
    ];

    function requestConfirmActivityParticipant(activity) {
        router.post(`/panel/dashboard/activity/${activity}/confirm`, {}, {
            preserveScroll: true,
            preserveState: true,
        });
    }
</script>

<Offcanvas bind:this={offcanvasRef} title={offcanvasTitle}>
    <div slot="content" let:close>
        <ActivityForm {activitySelected} {close} />
    </div>
</Offcanvas>

{#if activities}
    <Section {title} {actions}>
        {#if activities.data.length}
            <Carousel label={title}>
                {#each activities.data as item}
                {@const canParticipate = can.participate && !item.confirmations.some((conf) => conf.uuid === user.uuid)}
                <article class={["w-100 h-50 lg:w-116 shrink-0 rounded-md p-4 relative",
                    { "bg-gradient-orange-morning-aurora": item.allows_confirmations },
                    { "bg-gradient-blue-cerulean-glow": !item.allows_confirmations },
                ]}>
                    <div class={["font-noto-sans font-black italic uppercase text-xl flex items-center gap-1",
                        { "text-blue-marinho": item.allows_confirmations },
                        { "text-suspense-aurora": !item.allows_confirmations },
                    ]}>
                        {item.allows_confirmations ? item.title : item.author.nickname}
                    </div>
                    <div class={["font-noto-sans text-sm line-clamp-6 mt-1",
                        { "text-blue-marinho": item.allows_confirmations },
                        { "text-suspense-aurora": !item.allows_confirmations },
                    ]}>
                        {item.content}
                    </div>
                    {#if item.allows_confirmations}
                        <div class="flex gap-1 absolute bottom-3 left-4">
                            {#each item.confirmations.slice(0, 5) as conf}
                                <Tooltip>
                                    <div class="size-10 overflow-hidden rounded-full border-2 border-suspense-aurora bg-suspense-aurora shadow">
                                        <img
                                            src={resolvePlaceholderImage(conf.avatar, "avatar", conf.gender)}
                                            alt={conf.nickname}
                                            class="h-full w-full scale-[1.6] origin-top object-cover object-top"
                                            loading="lazy"
                                        />
                                    </div>
                                    <span slot="content">
                                        {conf.nickname}
                                    </span>
                                </Tooltip>
                            {/each}
                            {#if item.confirmations.length > 5}
                                <Tooltip>
                                    <span class="w-7 h-7 rounded-full bg-suspense-aurora flex items-center justify-center font-noto-sans text-xs font-black text-blue-night">
                                        +{item.confirmations.length - 5}
                                    </span>
                                    <div slot="content" class="px-1 py-1">
                                        <ul class="flex flex-col gap-1 text-left">
                                            {#each item.confirmations.slice(5) as conf}
                                                <li>
                                                    {conf.nickname}
                                                </li>
                                            {/each}
                                        </ul>
                                    </div>
                                </Tooltip>
                            {/if}
                        </div>
                    {/if}
                    <div class="flex gap-2 absolute bottom-3 right-4">
                        {#if can.update && variant === "administration"}
                            <IconButton
                                variant="edit"
                                label="Atualizar"
                                size="sm"
                                surface="dark"
                                class="hover:!brightness-100"
                                on:click={() => { activitySelected = item; offcanvasRef.open(); }}
                            />
                        {/if}
                        {#if variant !== "administration" && canParticipate && item.allows_confirmations}
                            <IconButton
                                variant="verify"
                                label="Participar"
                                size="sm"
                                surface="dark"
                                tone="accent"
                                class="hover:!brightness-100"
                                on:click={() => requestConfirmActivityParticipant(item.uuid)}
                            />
                        {/if}
                    </div>
                </article>
                {/each}
            </Carousel>
        {:else}
            <EmptyState
                title="Nenhum aviso ou atividade"
                description="Os avisos e atividades da equipe aparecerão aqui."
            />
        {/if}
    </Section>
{/if}
