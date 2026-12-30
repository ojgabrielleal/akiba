<script>
    import { useForm } from "@inertiajs/svelte";

    import { locutionIcons } from "@/lib/constants";
    import {
        Button,
        CheckboxInput,
        FormField,
        Modal,
        Preview,
        RadioInput,
        SectionDivider,
        SelectInput,
        TextInput,
    } from "@/lib/components/private";
    import { programFormPermissions } from "@/lib/utils";

    export let close = () => {};
    export let programSelected;
    export let users = null;

    const can = programFormPermissions();
    let iconModalRef;
    let phraseIndex;

    function buildScheduleRanges(schedules = []) {
        const weekly = schedules
            .filter((item) => item.recurrence_type === "weekly")
            .map((item) => ({
                recurrence_type: "weekly",
                start_uuid: item.uuid ?? null,
                start_at: null,
                finish_uuid: null,
                finish_at: null,
                day_of_week: item.day_of_week ?? 0,
                start_time: item.start_time ?? null,
                end_time: item.end_time ?? null,
            }));

        const dateSchedules = schedules.filter((item) => (item.recurrence_type ?? "date") === "date");
        const starts = dateSchedules
            .filter((item) => (item.action ?? "start_program") === "start_program")
            .sort((a, b) => (a.scheduled_at ?? "").localeCompare(b.scheduled_at ?? ""));
        const finishes = dateSchedules
            .filter((item) => item.action === "finish_program")
            .sort((a, b) => (a.scheduled_at ?? "").localeCompare(b.scheduled_at ?? ""));

        const usedFinishIndexes = new Set();
        const ranges = starts.map((start) => {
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
                    recurrence_type: "date",
                    start_uuid: start.uuid ?? null,
                    start_at: start.scheduled_at ?? null,
                    finish_uuid: finish.uuid ?? null,
                    finish_at: finish.scheduled_at ?? null,
                    day_of_week: 0,
                    start_time: null,
                    end_time: null,
                };
            }

            return {
                recurrence_type: "date",
                start_uuid: start.uuid ?? null,
                start_at: start.scheduled_at ?? null,
                finish_uuid: null,
                finish_at: null,
                day_of_week: 0,
                start_time: null,
                end_time: null,
            };
        });

        finishes.forEach((finish, idx) => {
            if (!usedFinishIndexes.has(idx)) {
                ranges.push({
                    recurrence_type: "date",
                    start_uuid: null,
                    start_at: null,
                    finish_uuid: finish.uuid ?? null,
                    finish_at: finish.scheduled_at ?? null,
                    day_of_week: 0,
                    start_time: null,
                    end_time: null,
                });
            }
        });

        return [...ranges, ...weekly];
    }

    function flattenScheduleRanges(ranges = []) {
        const result = [];
        for (const range of ranges) {
            if (range.recurrence_type === "weekly") {
                if (range.start_time !== null && range.start_time !== "") {
                    result.push({
                        uuid: range.start_uuid ?? null,
                        action: "start_program",
                        recurrence_type: "weekly",
                        day_of_week: Number(range.day_of_week ?? 0),
                        start_time: range.start_time,
                        end_time: range.end_time || null,
                        scheduled_at: null,
                    });
                }
                continue;
            }

            if (range.start_at) {
                result.push({
                    uuid: range.start_uuid ?? null,
                    action: "start_program",
                    recurrence_type: "date",
                    scheduled_at: range.start_at,
                });
            }
            if (range.finish_at) {
                result.push({
                    uuid: range.finish_uuid ?? null,
                    action: "finish_program",
                    recurrence_type: "date",
                    scheduled_at: range.finish_at,
                });
            }
        }
        return result;
    }

    function getScheduleRangeError(errors, ranges, rangeIndex, field) {
        let flatIndex = 0;
        for (let i = 0; i < ranges.length; i++) {
            const range = ranges[i];
            if (range.start_at) {
                if (i === rangeIndex && field === "start") {
                    return errors?.[`schedules.${flatIndex}.scheduled_at`] ?? null;
                }
                flatIndex++;
            }
            if (range.finish_at) {
                if (i === rangeIndex && field === "finish") {
                    return errors?.[`schedules.${flatIndex}.scheduled_at`] ?? null;
                }
                flatIndex++;
            }
        }
        return null;
    }

    let scheduleRanges = buildScheduleRanges(programSelected?.schedules ?? []);

    const form = useForm({
        _method: programSelected ? "PATCH" : "POST",
        user: programSelected?.host?.uuid ?? null,
        name: programSelected?.name ?? null,
        image: programSelected?.image ?? null,
        access_type: programSelected?.access_type ?? null,
        execution_mode: programSelected?.execution_mode ?? null,
        is_default_auto_dj: programSelected?.is_default_auto_dj ?? false,
        airtimes: programSelected?.airtimes ?? [],
        schedules: flattenScheduleRanges(scheduleRanges),
        phrases: programSelected?.phrases ?? [],
    });

    function submit() {
        if ($form.execution_mode !== "live" && $form.execution_mode !== "auto_dj") {
            $form.access_type = "private";
        }

        if ($form.execution_mode === "auto_dj") {
            $form.access_type = null;
        }

        $form.schedules = flattenScheduleRanges(scheduleRanges);

        let url = programSelected
            ? `/panel/radio/program/${programSelected.uuid}`
            : "/panel/radio/program";

        $form.post(url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: (page) => {
                if (page.props.flash?.type !== "error") {
                    close();
                }
            },
        });
    }

    function addAirtime() {
        $form.airtimes = [
            ...$form.airtimes,
            { uuid: null, day: null, hour: null },
        ];
    }

    function removeAirtime(index) {
        $form.airtimes = $form.airtimes.filter((_, i) => i !== index);
    }

    function addSchedule() {
        scheduleRanges = [
            ...scheduleRanges,
            {
                recurrence_type: "date",
                start_uuid: null,
                start_at: null,
                finish_uuid: null,
                finish_at: null,
                day_of_week: 0,
                start_time: null,
                end_time: null,
            },
        ];
    }

    function removeSchedule(index) {
        scheduleRanges = scheduleRanges.filter((_, i) => i !== index);
    }

    function addPhrase() {
        $form.phrases = [
            ...$form.phrases,
            { icon: null, text: null, decoration: null, texture: null },
        ];
    }

    function removePhrase(index) {
        $form.phrases = $form.phrases.filter((_, i) => i !== index);
    }
</script>

<Modal bind:this={iconModalRef} title="Selecionar ícone">
    <div slot="content" class="grid grid-cols-2 gap-3 sm:grid-cols-3">
        {#each locutionIcons as icon, index}
            <button
                type="button"
                class="cursor-pointer aspect-square rounded-md border p-2 bg-white  border-gray-300"
                aria-label={`Selecionar ${icon.alt}`}
                on:click={() => {
                    $form.phrases[phraseIndex].icon = icon.url;
                    iconModalRef.close();
                }}
            >
                <img
                    src={icon.url}
                    alt={icon.alt}
                    class="w-full h-full object-contain"
                    loading="lazy"
                />
            </button>
        {/each}
    </div>
</Modal>

<form on:submit|preventDefault={submit}>
    <FormField for="image" label="" error={$form.errors.image}>
        <Preview
            size="compact"
            tone="muted"
            color="muted"
            name="image"
            src={$form.image}
            oninput={(event) => ($form.image = event.target.files[0])}
            required={!programSelected}
            error={$form.errors.image}
        />
    </FormField>
    <FormField for="name" label="Programa" error={$form.errors.name}>
        <TextInput
            variant="offcanvas"
            id="name"
            type="text"
            name="name"
            bind:value={$form.name}
            error={$form.errors.name}
            required
        />
    </FormField>
    <FormField for="execution_mode" label="Formato de programa" error={$form.errors.execution_mode}>
        <SelectInput
            variant="offcanvas"
            id="execution_mode"
            name="execution_mode"
            bind:value={$form.execution_mode}
            error={$form.errors.execution_mode}
            on:change={(event) => {
                $form.access_type = null;
                $form.is_default_auto_dj = false;
                if(event.target.value !== "live" && event.target.value !== "auto_dj") $form.access_type = 'private';
            }}
            required
        >
            <option value={null} disabled>
                Selecione uma opção
            </option>
            <option value="live">
                Ao vivo
            </option>
            <option value="scheduled">
                Gravado
            </option>
            <option value="playlist">
                Playlist
            </option>
            <option value="auto_dj">
                Auto DJ
            </option>
        </SelectInput>
    </FormField>
    {#if $form.execution_mode === "auto_dj"}
        <div class="mb-4">
            <CheckboxInput
                id="is_default_auto_dj"
                name="is_default_auto_dj"
                label="Usar como Auto DJ padrão"
                bind:checked={$form.is_default_auto_dj}
            />
        </div>
    {/if}
    {#if $form.execution_mode === "live"}
        <FormField for="access-type-free" label="Este programa estará disponível a todos?" error={$form.errors.access_type}>
            <div class={["rounded-md border p-3",
                $form.errors.access_type ? "border-red-crimson" : "border-gray-300",
            ]}>
                <div class="mb-1">
                    <RadioInput
                        id="access-type-free"
                        name="access_type"
                        value="free"
                        label="Sim"
                        bind:group={$form.access_type}
                        error={$form.errors.access_type}
                    />
                </div>
                <div>
                    <RadioInput
                        id="access-type-private"
                        name="access_type"
                        value="private"
                        label="Não"
                        bind:group={$form.access_type}
                        error={$form.errors.access_type}
                    />
                </div>
            </div>
        </FormField>
    {/if}
    {#if ($form.execution_mode === "live" && $form.access_type === "private") || $form.execution_mode === "scheduled" || $form.execution_mode === "playlist" || $form.execution_mode === "auto_dj"}
        <FormField for="user" label="Locutor" error={$form.errors.user}>
            <SelectInput
                variant="offcanvas"
                id="user"
                name="user"
                bind:value={$form.user}
                error={$form.errors.user}
                required
            >
                <option value={null} disabled>
                    Selecione uma opção
                </option>
                {#each users.data as item}
                    <option value={item.uuid}>
                        {item.nickname}
                    </option>
                {/each}
            </SelectInput>
        </FormField>
    {/if}
    {#if $form.execution_mode !== "live"}
        <SectionDivider tone="ocean">Frases</SectionDivider>
        {#if $form.errors.phrases}
            <div class="mb-2 font-noto-sans text-sm text-red-crimson">
                {$form.errors.phrases}
            </div>
        {/if}
        <button
            type="button"
            class="cursor-pointer mb-2 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
            on:click={() => addPhrase()}
        >
            <img
                src="/svg/plus.svg"
                alt=""
                aria-hidden="true"
                class="w-5 filter-blue-ocean"
                loading="lazy"
            />
            Adicionar frase
        </button>
        {#if $form.phrases}
            {#each $form.phrases as phrase, index}
                <div class="mb-4 border border-gray-400 p-4 rounded-md">
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="cursor-pointer w-16 h-16 rounded-md border border-gray-400 bg-white flex items-center justify-center overflow-hidden"
                            aria-label="Selecionar ícone"
                            on:click={() => {
                                phraseIndex = index;
                                iconModalRef.open();
                            }}
                        >
                            {#if phrase.icon}
                                <img
                                    src={phrase.icon}
                                    alt=""
                                    aria-hidden="true"
                                    class="w-full h-full object-contain"
                                    loading="lazy"
                                />
                            {:else}
                                <img
                                    src="/svg/plus.svg"
                                    alt=""
                                    aria-hidden="true"
                                    class="w-6 filter-blue-ocean"
                                    loading="lazy"
                                />
                            {/if}
                        </button>
                    <FormField for={`phrase-${index}`} label="Frase" spacing="sm" error={$form.errors[`phrases.${index}.phrase`] ?? $form.errors[`phrases.${index}.text`]}>
                        <TextInput
                            variant="offcanvas"
                            id={`phrase-${index}`}
                            name={`phrases[${index}][phrase]`}
                            bind:value={phrase.text}
                            error={$form.errors[`phrases.${index}.phrase`] ?? $form.errors[`phrases.${index}.text`]}
                            required
                        />
                    </FormField>
                    </div>
                    <button
                        type="button"
                        class="cursor-pointer mt-4 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
                        on:click={() => removePhrase(index)}
                    >
                        <img
                            src="/svg/close.svg"
                            alt=""
                            aria-hidden="true"
                            class="w-5 filter-blue-ocean"
                            loading="lazy"
                        />
                        Remover
                    </button>
                </div>
            {/each}
        {/if}
    {/if}
    {#if $form.execution_mode !== "live"}
        <SectionDivider tone="ocean">Agendamentos</SectionDivider>
        {#if $form.errors.schedules}
            <div class="mb-2 font-noto-sans text-sm text-red-crimson">
                {$form.errors.schedules}
            </div>
        {/if}
        <button
            type="button"
            class="cursor-pointer mb-2 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
            on:click={() => addSchedule()}
        >
            <img
                src="/svg/plus.svg"
                alt=""
                aria-hidden="true"
                class="w-5 filter-blue-ocean"
                loading="lazy"
            />
            Adicionar agendamento
        </button>
        {#if scheduleRanges}
            {#each scheduleRanges as schedule, index}
                <div class="mb-4 border border-gray-400 p-4 rounded-md">
                    <FormField for={`schedule-type-${index}`} label="Tipo" spacing="sm">
                        <SelectInput
                            variant="offcanvas"
                            id={`schedule-type-${index}`}
                            name={`schedules[${index}][recurrence_type]`}
                            bind:value={schedule.recurrence_type}
                        >
                            <option value="date">
                                Por data
                            </option>
                            <option value="weekly">
                                Por dia da semana
                            </option>
                        </SelectInput>
                    </FormField>
                    {#if schedule.recurrence_type === "weekly"}
                        <FormField for={`schedule-day-${index}`} label="Dia da semana" spacing="sm">
                            <SelectInput
                                variant="offcanvas"
                                id={`schedule-day-${index}`}
                                name={`schedules[${index}][day_of_week]`}
                                bind:value={schedule.day_of_week}
                            >
                                <option value={0}>Domingo</option>
                                <option value={1}>Segunda</option>
                                <option value={2}>Terça</option>
                                <option value={3}>Quarta</option>
                                <option value={4}>Quinta</option>
                                <option value={5}>Sexta</option>
                                <option value={6}>Sábado</option>
                            </SelectInput>
                        </FormField>
                        <FormField for={`schedule-start-time-${index}`} label="Das" spacing="sm">
                            <TextInput
                                variant="offcanvas"
                                id={`schedule-start-time-${index}`}
                                type="time"
                                name={`schedules[${index}][start_time]`}
                                bind:value={schedule.start_time}
                                required
                            />
                        </FormField>
                        <FormField for={`schedule-end-time-${index}`} label="Até (opcional)" spacing="sm">
                            <TextInput
                                variant="offcanvas"
                                id={`schedule-end-time-${index}`}
                                type="time"
                                name={`schedules[${index}][end_time]`}
                                bind:value={schedule.end_time}
                            />
                        </FormField>
                    {:else}
                        <FormField for={`schedule-start-${index}`} label="Início" spacing="sm" error={getScheduleRangeError($form.errors, scheduleRanges, index, "start")}>
                            <TextInput
                                variant="offcanvas"
                                id={`schedule-start-${index}`}
                                type="datetime-local"
                                name={`schedules[${index}][start_at]`}
                                bind:value={schedule.start_at}
                                error={getScheduleRangeError($form.errors, scheduleRanges, index, "start")}
                                required
                            />
                        </FormField>
                        <FormField for={`schedule-finish-${index}`} label="Encerramento (opcional)" spacing="sm" error={getScheduleRangeError($form.errors, scheduleRanges, index, "finish")}>
                            <TextInput
                                variant="offcanvas"
                                id={`schedule-finish-${index}`}
                                type="datetime-local"
                                name={`schedules[${index}][finish_at]`}
                                bind:value={schedule.finish_at}
                                error={getScheduleRangeError($form.errors, scheduleRanges, index, "finish")}
                                min={schedule.start_at || undefined}
                            />
                        </FormField>
                    {/if}
                    <button
                        type="button"
                        class="cursor-pointer mt-4 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
                        on:click={() => removeSchedule(index)}
                    >
                        <img
                            src="/svg/close.svg"
                            alt=""
                            aria-hidden="true"
                            class="w-5 filter-blue-ocean"
                            loading="lazy"
                        />
                        Remover
                    </button>
                </div>
            {/each}
        {/if}
    {:else if $form.execution_mode === "live" && $form.access_type === "private"}
        <SectionDivider tone="ocean">Grade de programação</SectionDivider>
        <button
            type="button"
            class="cursor-pointer mb-2 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
            on:click={() => addAirtime()}
        >
            <img
                src="/svg/plus.svg"
                alt=""
                aria-hidden="true"
                class="w-5 filter-blue-ocean"
                loading="lazy"
            />
            Adicionar horário
        </button>
        {#if $form.airtimes}
            {#each $form.airtimes as schedule, index}
                <div class="mb-4 border border-gray-400 p-4 rounded-md">
                    <FormField for={`day-${index}`} label="Dia da semana" spacing="sm" error={$form.errors[`airtimes.${index}.day`]}>
                        <SelectInput
                            variant="offcanvas"
                            id={`day-${index}`}
                            name={`airtimes[${index}][day]`}
                            bind:value={schedule.day}
                            error={$form.errors[`airtimes.${index}.day`]}
                        >
                            <option value={0}>
                                Domingo
                            </option>
                            <option value={1}>
                                Segunda
                            </option>
                            <option value={2}>
                                Terça
                            </option>
                            <option value={3}>
                                Quarta
                            </option>
                            <option value={4}>
                                Quinta
                            </option>
                            <option value={5}>
                                Sexta
                            </option>
                            <option value={6}>
                                Sábado
                            </option>
                        </SelectInput>
                    </FormField>
                    <FormField for={`hour-${index}`} label="Horário" spacing="sm" error={$form.errors[`airtimes.${index}.hour`]}>
                        <TextInput
                            variant="offcanvas"
                            id={`hour-${index}`}
                            type="time"
                            name={`airtimes[${index}][hour]`}
                            bind:value={schedule.hour}
                            error={$form.errors[`airtimes.${index}.hour`]}
                        />
                    </FormField>
                    <button
                        type="button"
                        class="cursor-pointer mt-4 flex items-center gap-[0.2rem] text-blue-ocean text-md font-noto-sans"
                        on:click={() => removeAirtime(index)}
                    >
                        <img
                            src="/svg/close.svg"
                            alt=""
                            aria-hidden="true"
                            class="w-5 filter-blue-ocean"
                            loading="lazy"
                        />
                        Remover
                    </button>
                </div>
            {/each}
        {/if}
    {/if}
    {#if can.create || can.update}
        <Button
            type="submit"
            variant="secondary"
            shape="pill"
            loading={$form.processing}
        >
            {programSelected ? "Atualizar" : "Cadastrar"}
        </Button>
    {/if}
</form>
