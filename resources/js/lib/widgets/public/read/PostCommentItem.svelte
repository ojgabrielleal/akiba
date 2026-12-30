<script>
    import { router } from "@inertiajs/svelte";
    import { IconButton } from "@/lib/components/public";
    import { resolvePlaceholderImage, themeClass } from "@/lib/utils";

    export let post = {};
    export let item = {};
    export let oauth = null;
    export let depth = 0;
    export let isLast = false;
    export let commentBasePath = `/materia/${post.slug}`;

    let editing = false;
    let replying = false;
    let editComment = item.comment ?? "";
    let replyComment = "";

    $: replies = item.replies ?? [];
    $: canReply = Boolean(oauth?.authenticated);
    $: nested = depth > 0;
    $: isHidden = item.status === "hidden";
    $: isPending = item.status === "pending";
    $: canOwnerDelete = item.can_delete && !item.can_moderate_delete;
    $: canShowModeration = item.can_approve || item.can_hide || item.can_restore || item.can_moderate_delete;
    $: actionButtonClass = "public-comment-action-button group size-[18px]";
    $: actionIconClass = [
        "public-comment-action-icon h-[14px] w-[14px] opacity-70 group-hover:text-orange-amber group-hover:opacity-100",
        themeClass("text", "suspense-aurora", { fixed: true }),
        themeClass("text", "blue-night", { fixed: true, theme: "light" }),
    ];

    const fallbackAvatar = (event, gender = null) => {
        event.currentTarget.src = resolvePlaceholderImage(null, "avatar", gender);
    };

    const cancelEdit = () => {
        editing = false;
        editComment = item.comment ?? "";
    };

    const submitEdit = () => {
        router.patch(`${commentBasePath}/comment/${item.uuid}`, {
            comment: editComment,
        }, {
            only: ["comments"],
            preserveScroll: true,
            onSuccess: () => {
                editing = false;
            },
        });
    };

    const submitReply = () => {
        router.post(`${commentBasePath}/comment`, {
            comment: replyComment,
            parent_uuid: item.uuid,
        }, {
            only: ["comments"],
            preserveScroll: true,
            onSuccess: () => {
                replyComment = "";
                replying = false;
            },
        });
    };

    const deleteComment = () => {
        router.delete(`${commentBasePath}/comment/${item.uuid}`, {
            only: ["comments"],
            preserveScroll: true,
        });
    };

    const moderateComment = (action, method = "patch") => {
        const url = `${commentBasePath}/comment/${item.uuid}/${action}`;
        const options = {
            only: ["comments"],
            preserveScroll: true,
        };

        if (method === "delete") {
            router.delete(url, options);
            return;
        }

        router.patch(url, {}, options);
    };
</script>

<div class="relative min-w-0">
    <div class={["relative flex min-w-0 items-start", nested ? "gap-2 sm:gap-[26px]" : "gap-2.5 sm:gap-[28px]"]}>
        {#if nested}
            <svg
                class={[
                    "absolute top-0 z-10 hidden h-[28px] w-[32px] overflow-visible sm:block",
                    isLast ? "-left-[39.9px]" : "-left-[39.5px]",
                ]}
                viewBox="0 0 32 28"
                fill="none"
                aria-hidden="true"
            >
                <path
                    d="M0.7 0 V14 A10 10 0 0 0 11 24 H22"
                    stroke="#0091ff"
                    stroke-width="4"
                    stroke-linecap="butt"
                    stroke-linejoin="round"
                />
                <path d="M22 19 L33 24 L22 29 Z" fill="#0091ff" />
            </svg>
            {#if isLast}
                <span class="public-comment-thread-mask absolute -left-[41px] top-[17px] bottom-[-14px] z-[5] hidden w-[4px] bg-blue-marinho sm:block"></span>
            {/if}
        {/if}

        <div class={[
            "relative z-10 shrink-0 overflow-hidden rounded-full border-2 border-neutral-gray/35 bg-transparent sm:border-[3px]",
            nested ? "mt-[1px] size-8 sm:size-[44px]" : "mt-[2px] size-10 sm:size-[56px]",
        ]}>
            <img
                src={resolvePlaceholderImage(item.author?.avatar, "avatar", item.author?.gender)}
                alt=""
                aria-hidden="true"
                class="h-full w-full scale-[1.6] origin-top object-cover object-top"
                on:error={(event) => fallbackAvatar(event, item.author?.gender)}
            />
        </div>

        <article class={[
            "public-comment-card relative min-h-[58px] min-w-0 flex-1 rounded-[7px] border border-transparent bg-blue-ocean px-3 py-2 shadow-none sm:px-[18px] sm:py-[10px] sm:before:absolute sm:before:left-[-20px] sm:before:top-[16px] sm:before:size-0 sm:before:border-y-[13px] sm:before:border-r-[21px] sm:before:border-y-transparent sm:before:border-r-blue-ocean sm:before:content-[''] sm:after:absolute sm:after:left-[-18px] sm:after:top-[17px] sm:after:size-0 sm:after:border-y-[12px] sm:after:border-r-[20px] sm:after:border-y-transparent sm:after:border-r-blue-ocean sm:after:content-['']",
            themeClass("bg", "neutral-light", { fixed: true, theme: "light" }),
            themeClass("text", "blue-night", { fixed: true, theme: "light" }),
            "[[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:before:border-r-[#e8e8e8] [[data-public-theme=light]_&]:after:border-r-[#e8e8e8]",
            isHidden ? "opacity-70 outline outline-1 outline-blue-skywave/40" : "",
        ]}>
            <div class="grid min-w-0 gap-2 sm:flex sm:items-start sm:justify-between sm:gap-4">
                <div class={["min-w-0", themeClass("text", "suspense-aurora", { fixed: true }), themeClass("text", "blue-night", { fixed: true, theme: "light" })]}>
                    <div class="flex min-w-0 flex-wrap items-center gap-x-[7px] gap-y-1 leading-none">
                        <p class="max-w-full truncate text-[11px] font-black uppercase italic leading-none tracking-normal text-current sm:text-[12px]">
                            {item.author?.name}
                        </p>
                        <span class="text-[10px] font-black leading-none text-current opacity-55 sm:text-[11px]">
                            • {item.created_at}{item.is_edited ? " · editado" : ""}
                        </span>
                        {#if isHidden}
                            <span class="rounded-[2px] bg-blue-night/70 px-2 py-0.5 text-[10px] font-black leading-none text-orange-amber uppercase italic">
                                Oculto
                            </span>
                        {:else if isPending}
                            <span class={["rounded-[2px] bg-orange-amber px-2 py-0.5 text-[10px] font-black leading-none uppercase italic", themeClass("text", "blue-night", { fixed: true })]}>
                                Pendente
                            </span>
                        {/if}
                    </div>
                </div>

                <div class="flex shrink-0 flex-wrap justify-start gap-[7px] pt-px sm:justify-end">
                    {#if canReply && !nested}
                        <IconButton
                            variant="reply"
                            label="Responder"
                            size="sm"
                            tone="fixed"
                            surface="transparent"
                            tooltipPosition="bottom"
                            interactive={false}
                            iconClass={actionIconClass}
                            class={actionButtonClass}
                            on:click={() => replying = !replying}
                        />
                    {/if}
                    {#if item.can_edit}
                        <IconButton
                            variant="edit"
                            label="Editar"
                            size="sm"
                            tone="fixed"
                            surface="transparent"
                            tooltipPosition="bottom"
                            interactive={false}
                            iconClass={actionIconClass}
                            class={actionButtonClass}
                            on:click={() => editing = true}
                        />
                    {/if}
                    {#if canOwnerDelete}
                        <IconButton
                            variant="trash"
                            label="Apagar"
                            size="sm"
                            tone="fixed"
                            surface="transparent"
                            tooltipPosition="bottom"
                            interactive={false}
                            iconClass={actionIconClass}
                            class={actionButtonClass}
                            on:click={deleteComment}
                        />
                    {/if}
                    {#if canShowModeration}
                        {#if item.can_approve && isPending}
                            <IconButton
                                icon="/svg/eye.svg"
                                label="Aprovar"
                                size="sm"
                                tone="fixed"
                                surface="transparent"
                                tooltipPosition="bottom"
                                interactive={false}
                                iconClass={actionIconClass}
                                class={actionButtonClass}
                                on:click={() => moderateComment("approve")}
                            />
                        {/if}
                        {#if item.can_hide && !isHidden}
                            <IconButton
                                icon="/svg/close.svg"
                                label="Ocultar"
                                size="sm"
                                tone="fixed"
                                surface="transparent"
                                tooltipPosition="bottom"
                                interactive={false}
                                iconClass={actionIconClass}
                                class={actionButtonClass}
                                on:click={() => moderateComment("hide")}
                            />
                        {/if}
                        {#if item.can_restore && isHidden}
                            <IconButton
                                icon="/svg/return.svg"
                                label="Restaurar"
                                size="sm"
                                tone="fixed"
                                surface="transparent"
                                tooltipPosition="bottom"
                                interactive={false}
                                iconClass={actionIconClass}
                                class={actionButtonClass}
                                on:click={() => moderateComment("restore")}
                            />
                        {/if}
                        {#if item.can_moderate_delete}
                            <IconButton
                                variant="trash"
                                label="Excluir definitivamente"
                                size="sm"
                                tone="fixed"
                                surface="transparent"
                                tooltipPosition="bottom"
                                interactive={false}
                                iconClass={actionIconClass}
                                class={actionButtonClass}
                                on:click={() => moderateComment("moderate", "delete")}
                            />
                        {/if}
                    {/if}
                </div>
            </div>

            {#if editing}
                <form class="grid gap-3" on:submit|preventDefault={submitEdit}>
                    <textarea
                        bind:value={editComment}
                        rows="4"
                        maxlength="1000"
                        class={["public-comment-input min-h-24 w-full min-w-0 resize-none rounded-md border-2 border-blue-skywave/30 bg-blue-marinho px-3 py-2.5 text-sm font-bold text-suspense-aurora focus:outline-none sm:px-4 sm:py-3", themeClass("bg", "neutral-light", { fixed: true, theme: "light" }), themeClass("text", "blue-night", { fixed: true, theme: "light" }), themeClass("placeholder", "suspense-aurora", { fixed: true }), themeClass("placeholder", "blue-night/45", { theme: "light" })]}
                    ></textarea>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="cursor-pointer rounded-full bg-blue-cerulean px-4 py-2 text-xs font-black text-suspense-aurora uppercase italic"
                            on:click={cancelEdit}
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            class={["cursor-pointer rounded-full bg-orange-amber px-4 py-2 text-xs font-black uppercase italic disabled:cursor-not-allowed disabled:opacity-50", themeClass("text", "blue-night", { fixed: true })]}
                            disabled={!editComment.trim()}
                        >
                            Salvar
                        </button>
                    </div>
                </form>
            {:else}
                <p class={["mt-[6px] whitespace-pre-line break-words text-[13px] font-semibold leading-[1.4] tracking-normal sm:text-[15px] sm:leading-[1.35]", themeClass("text", "suspense-aurora", { fixed: true }), themeClass("text", "blue-night", { fixed: true, theme: "light" })]}>
                    {item.comment}
                </p>
            {/if}

            {#if replying}
                <form class="mt-4 grid gap-3" on:submit|preventDefault={submitReply}>
                    <textarea
                        bind:value={replyComment}
                        rows="3"
                        maxlength="1000"
                        placeholder="Escreva sua resposta..."
                        class={["public-comment-input min-h-20 w-full min-w-0 resize-none rounded-md border-2 border-blue-skywave/30 bg-blue-marinho px-3 py-2.5 text-sm font-bold text-suspense-aurora focus:outline-none sm:px-4 sm:py-3", themeClass("bg", "neutral-light", { fixed: true, theme: "light" }), themeClass("text", "blue-night", { fixed: true, theme: "light" }), themeClass("placeholder", "suspense-aurora", { fixed: true }), themeClass("placeholder", "blue-night/45", { theme: "light" })]}
                    ></textarea>
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="cursor-pointer rounded-full bg-blue-cerulean px-4 py-2 text-xs font-black text-suspense-aurora uppercase italic"
                            on:click={() => replying = false}
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            class={["cursor-pointer rounded-full bg-orange-amber px-4 py-2 text-xs font-black uppercase italic disabled:cursor-not-allowed disabled:opacity-50", themeClass("text", "blue-night", { fixed: true })]}
                            disabled={!replyComment.trim()}
                        >
                            Responder
                        </button>
                    </div>
                </form>
            {/if}
        </article>
    </div>

    {#if replies.length}
        <div class="relative mt-3 grid min-w-0 gap-3 pl-5 sm:mt-[16px] sm:gap-[14px] sm:pl-[66px] sm:before:absolute sm:before:bottom-[35px] sm:before:left-[25px] sm:before:top-[-48px] sm:before:w-[4px] sm:before:bg-[#0091ff] sm:before:content-['']">
            {#each replies as reply, index}
                <svelte:self post={post} item={reply} {oauth} {commentBasePath} depth={depth + 1} isLast={index === replies.length - 1} />
            {/each}
        </div>
    {/if}
</div>
