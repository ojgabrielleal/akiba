<script>
    import { router } from "@inertiajs/svelte";

    import { EmptyState, GridList, IconButton, Offcanvas, Section } from "@/lib/components/private/";
    import { ProgramForm } from "@/lib/widgets/private";
    import { programPermissions, resolveDateTime, resolveDay, resolveHour, resolvePlaceholderImage } from "@/lib/utils";

    export let title;
    export let programs = null;
    export let users = null;

    const can = programPermissions();
    let selectedExecutionMode = "live";
    let offcanvasRef;
    let programSelected = null;
    $: offcanvasTitle = programSelected?.name ?? "Cadastrar Programa";
    $: selectedPrograms = programs?.data?.[selectedExecutionMode] ?? [];

    function formatShortDate(value) {
        if (!value) return "";
        const [datePart] = String(value).split("T");
        const [year, month, day] = datePart.split("-");
        if (!year || !month || !day) return datePart;
        return `${day}/${month}/${year}`;
    }

    function formatShortTime(value) {
        if (!value) return "";
        const timePart = String(value).includes("T") ? String(value).split("T")[1] : String(value);
        const [hour, minute] = timePart.split(":");
        if (!hour || !minute) return timePart;
        return `${hour}h${minute}`;
    }

    function formatProgramSchedules(schedules = []) {
        const weekly = schedules
            .filter((item) => item.recurrence_type === "weekly")
            .map((item) => ({
                label: resolveDay(item.day_of_week),
                time: item.end_time
                    ? `${formatShortTime(item.start_time)} - ${formatShortTime(item.end_time)}`
                    : formatShortTime(item.start_time),
            }));

        const dateSchedules = schedules.filter((item) => (item.recurrence_type ?? "date") === "date");
        const starts = dateSchedules
            .filter((item) => (item.action ?? "start_program") === "start_program")
            .sort((a, b) => (a.scheduled_at ?? "").localeCompare(b.scheduled_at ?? ""));
        const finishes = dateSchedules
            .filter((item) => item.action === "finish_program")
            .sort((a, b) => (a.scheduled_at ?? "").localeCompare(b.scheduled_at ?? ""));

        const usedFinishIndexes = new Set();
        const rows = starts.map((start) => {
            const finishIndex = finishes.findIndex(
                (finish, idx) =>
                    !usedFinishIndexes.has(idx) &&
                    (!start.scheduled_at ||
                        !finish.scheduled_at ||
                        finish.scheduled_at >= start.scheduled_at)
            );

            if (finishIndex !== -1) {
                usedFinishIndexes.add(finishIndex);
                const finish = finishes[finishIndex];
                return {
                    label: formatShortDate(start.scheduled_at),
                    time: `${formatShortTime(start.scheduled_at)} - ${formatShortTime(finish.scheduled_at)}`,
                };
            }

            return {
                label: formatShortDate(start.scheduled_at),
                time: formatShortTime(start.scheduled_at),
            };
        });

        finishes.forEach((finish, idx) => {
            if (!usedFinishIndexes.has(idx)) {
                rows.push({
                    label: formatShortDate(finish.scheduled_at),
                    time: formatShortTime(finish.scheduled_at),
                });
            }
        });

        return [...rows, ...weekly];
    }

    let actions = [
        {
            title: "Cadastrar",
            icon: "/svg/plus.svg",
            permission: can.create,
            onClick: () => {
                offcanvasRef.open();
                programSelected = null;
            }
        },
    ];

    $: filters = [
        {
            title: "Ao vivo",
            execution_mode: "live",
            icon: "/svg/onair.svg",
        },
        {
            title: "Agendados",
            execution_mode: "scheduled",
            icon: "/svg/bestAvaliable.svg",
        },
        {
            title: "Playlists",
            execution_mode: "playlist",
            icon: "/svg/disc.svg",
        },
        {
            title: "Auto DJ",
            execution_mode: "auto_dj",
            icon: "/svg/robot.svg",
        },
    ];

    function requestDeactivateProgram(program) {
        router.patch(`/panel/radio/program/${program}/deactivate`, {}, {
            preserveScroll: true,
            preserveState: true,
        });
    }
</script>

<Offcanvas bind:this={offcanvasRef} title={offcanvasTitle}>
    <div slot="content" let:close>
        <ProgramForm {programSelected} {users} {close} />
    </div>
</Offcanvas>

{#if programs}
    <Section {title} {actions}>
        <div class="flex flex-wrap justify-center gap-8 mt-5" role="group" aria-label="Filtrar programas por formato">
            {#each filters as item}
                <button
                    type="button"
                    aria-pressed={selectedExecutionMode === item.execution_mode}
                    class={["cursor-pointer flex items-center gap-1 text-lg font-noto-sans font-extrabold italic uppercase hover:text-blue-skywave group/item", 
                        {"text-blue-skywave": selectedExecutionMode === item.execution_mode},
                        {"text-neutral-gray": selectedExecutionMode !== item.execution_mode}
                    ]}
                    on:click={() => selectedExecutionMode = item.execution_mode}
                >
                    <img
                        src={item.icon}
                        alt=""
                        aria-hidden="true"
                        class={["w-5 group-hover/item:filter-blue-skywave", 
                            {"filter-blue-skywave": selectedExecutionMode === item.execution_mode},
                            {"filter-neutral-gray": selectedExecutionMode !== item.execution_mode}
                        ]}
                        loading="lazy"
                    />
                    {item.title}
                </button>
            {/each}
        </div>
        {#if selectedPrograms.length > 0}
        <GridList preset="wide" class="mt-10">
            {#each selectedPrograms as item}
                {@const displayHost = item.display_host ?? item.host}
                <li>
                    <article class="w-full">
                    <div>
                        <img
                            class="w-40 mb-3"
                            src={resolvePlaceholderImage(item.image, "program")}
                            alt={item.name}
                            loading="lazy"
                        />
                        <div class="w-full h-13 flex items-center rounded-md px-3 bg-suspense-aurora relative mb-2">
                            <div class="w-36 min-w-0 flex items-center gap-1 text-blue-ocean text-sm font-noto-sans font-extrabold italic uppercase">
                                <span class="shrink-0 not-italic font-normal text-[0.7rem]">
                                    Com:
                                </span>
                                <span class="block min-w-0 flex-1 truncate">
                                    {displayHost?.nickname ?? "Livre"}
                                </span>
                            </div>
                            {#if item.execution_mode === "live"}
                                <div class={["z-10 absolute bottom-2 right-22 px-2 rounded-xl float-end text-center text-[0.6rem] text-suspense-aurora font-noto-sans font-extrabold italic uppercase",
                                    {'bg-neutral-gray': displayHost?.is_virtual ?? true},
                                    {'bg-green-mint': displayHost && !displayHost.is_virtual}
                                ]}>
                                    {displayHost?.is_virtual ? "Robô" : displayHost ? 'Humano' : 'Aberto'}
                                </div>
                            {/if}
                            <div class="flex gap-1 absolute bottom-3 right-4 z-10">
                                {#if can.deactivate}
                                    <IconButton
                                        variant="trash"
                                        label="Desativar"
                                        size="sm"
                                        on:click={() => requestDeactivateProgram(item.uuid)}
                                    />
                                {/if}
                                {#if can.update}
                                    <IconButton
                                        variant="edit"
                                        label="Atualizar"
                                        size="sm"
                                        on:click={() => {
                                                programSelected = item;
                                                offcanvasRef.open();
                                            }}
                                    />
                                {/if}
                            </div>
                            <img
                                class="w-36 aspect-square absolute right-0 bottom-0 object-cover object-top"
                                src={resolvePlaceholderImage(displayHost?.avatar, "avatar", displayHost?.gender)}
                                alt={displayHost?.nickname ?? "Livre"}
                                loading="lazy"
                            />
                        </div>
                        {#if item.airtimes.length > 0}
                            {#each item.airtimes as schedule}
                                <dl class="w-full rounded-md py-2 px-4 bg-suspense-aurora flex justify-between mb-2">
                                    <dt class="block text-blue-marinho text-sm font-noto-sans italic uppercase font-extrabold">
                                        {resolveDay(schedule.day)}
                                    </dt>
                                    <dd class="block text-blue-marinho text-sm font-noto-sans italic uppercase font-extrabold">
                                        {resolveHour(schedule.hour)}
                                    </dd>
                                </dl>
                            {/each}
                        {:else}
                            {#each formatProgramSchedules(item.schedules) as schedule}
                                <dl class="w-full rounded-md py-2 px-4 bg-suspense-aurora flex justify-between mb-2">
                                    <dt class="block text-blue-marinho text-sm font-noto-sans italic uppercase font-extrabold">
                                        {schedule.label}
                                    </dt>
                                    <dd class="block text-blue-marinho text-sm font-noto-sans italic uppercase font-extrabold">
                                        {schedule.time}
                                    </dd>
                                </dl>
                            {/each}
                        {/if}
                    </div>
                    </article>
                </li>
            {/each}
        </GridList>
        {:else}
            <EmptyState
                class="mt-10"
                title="Nenhum programa encontrado"
                description="Não há programas cadastrados neste formato."
            />
        {/if}
    </Section>
{/if}
