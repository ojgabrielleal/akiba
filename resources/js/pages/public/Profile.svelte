<script>
    import { page, router, useForm } from "@inertiajs/svelte";
    import { Meta } from "@/lib/components/shared";
    import {
        Button,
        FormField,
        MaskIcon,
        TextArea,
        TextInput,
        Tooltip,
    } from "@/lib/components/public";
    import { Layout } from "@/lib/layouts/public";
    import { publicAnimations } from "@/lib/constants/public/animation";
    import {
        consumePendingOAuthAction,
        dispatchOAuthAction,
        OAuthAction,
        rememberOAuthAction,
        resolvePlaceholderImage,
        themeClass,
    } from "@/lib/utils";

    $: ({ onair, stream, flash, oauth } = $page.props);
    $: pageUrl = $page.url;
    $: profile = oauth?.profile ?? null;
    $: internal = Boolean(oauth?.is_member);
    $: avatar = profile?.avatar || "/img/placeholders/avatar.webp";
    $: nickname = profile?.nickname || profile?.name || profile?.username || "Perfil";
    $: provider = profile?.provider || "google";
    $: providerLabel = provider === "discord" ? "Discord" : provider === "google" ? "Google" : provider;
    $: providerIcon = provider === "discord" ? "/svg/discord.svg" : "/svg/google.svg";
    $: badges = profile?.badges ?? [];
    $: endpoint = internal ? "/member-profile" : "/profile";

    const emptyTopAnime = (position = null) => ({
        position,
        anime_theme_list_id: null,
        slug: null,
        name: "",
        image: null,
        metadata: null,
    });

    const normalizeTopAnimes = (topAnimes = []) => [1, 2, 3].map((position) => {
        const anime = topAnimes.find((item) => item.position === position) ?? null;

        return anime?.name ? { ...emptyTopAnime(position), ...anime, position } : emptyTopAnime(position);
    });

    const initialOauth = $page.props.oauth ?? {};
    const initialProfile = initialOauth?.profile ?? null;
    const initialInternal = Boolean(initialOauth?.is_member);

    const form = useForm({
        _method: "PATCH",
        avatar: null,
        nickname: initialProfile?.nickname || initialProfile?.name || initialProfile?.username || "",
        email: initialProfile?.email ?? "",
        birth_date: initialProfile?.birth_date ?? "",
        address: initialProfile?.address ?? "",
        city: initialProfile?.city ?? "",
        state: initialProfile?.state ?? "",
        country: initialProfile?.country ?? "",
        bio: initialInternal ? initialProfile?.bio ?? "" : "",
        top_anime: initialProfile?.top_anime?.name ? initialProfile.top_anime : emptyTopAnime(),
        top_animes: normalizeTopAnimes(initialProfile?.top_animes ?? []),
    });

    let activeTab = "profile";
    let avatarPreview = avatar;
    $: if (!$form.avatar) avatarPreview = avatar;

    $: selectedTopAnimes = internal
        ? $form.top_animes.filter((anime) => anime.name)
        : ($form.top_anime?.name ? [$form.top_anime] : []);

    $: showAnimesTab = true;

    let topAnimeQuery = "";
    let topAnimeResults = [];
    let topAnimeSearching = false;
    let topAnimeSearched = false;
    let topAnimeApiAvailable = true;
    let topAnimeSearchError = null;
    let editingFavoriteAnime = !initialProfile?.top_anime?.name;

    const syncProvider = () => {
        const currentPath = `${window.location.pathname}${window.location.search}`;
        rememberOAuthAction(OAuthAction.OPEN_PROFILE);
        window.location.assign(`/oauth/${provider}/redirect?intent=resync&redirect=${encodeURIComponent(currentPath)}`);
    };

    const resumePendingAction = () => {
        const pendingAction = consumePendingOAuthAction();

        if (pendingAction && pendingAction !== OAuthAction.OPEN_PROFILE) {
            setTimeout(() => dispatchOAuthAction(pendingAction));
        }
    };

    const searchTopAnime = async () => {
        const query = topAnimeQuery.trim();

        topAnimeSearchError = null;
        topAnimeResults = [];
        topAnimeSearched = false;
        topAnimeApiAvailable = true;

        if (query.length < 2) {
            topAnimeSearchError = "Digite pelo menos 2 caracteres.";
            return;
        }

        topAnimeSearching = true;

        try {
            const response = await fetch(`/api/anime-themes/anime/search?query=${encodeURIComponent(query)}`);

            if (!response.ok) {
                throw new Error("Não foi possível buscar animes agora.");
            }

            const data = await response.json();
            topAnimeResults = Array.isArray(data) ? data : (Array.isArray(data?.results) ? data.results : []);
            topAnimeApiAvailable = Array.isArray(data) ? true : (data?.api_available ?? true);
            topAnimeSearched = true;
        } catch (error) {
            topAnimeSearchError = error.message;
        } finally {
            topAnimeSearching = false;
        }
    };

    const handleTopAnimeKeydown = (event) => {
        if (event.key !== "Enter") return;

        event.preventDefault();
        searchTopAnime();
    };

    const clearAnimeSearch = () => {
        topAnimeQuery = "";
        topAnimeResults = [];
        topAnimeSearched = false;
        topAnimeApiAvailable = true;
        topAnimeSearchError = null;
    };

    const selectTopAnime = (anime) => {
        $form.top_anime = {
            position: null,
            anime_theme_list_id: anime.anime_theme_list_id,
            slug: anime.slug,
            name: anime.name,
            image: anime.image,
            metadata: anime.metadata,
        };
        clearAnimeSearch();
        editingFavoriteAnime = false;
    };

    const submit = () => {
        if (internal) {
            $form.post(endpoint, {
                preserveScroll: true,
                forceFormData: true,
                onSuccess: resumePendingAction,
            });
            return;
        }

        $form.patch(endpoint, {
            preserveScroll: true,
            onSuccess: resumePendingAction,
        });
    };

    const changeAvatar = (event) => {
        if (!internal) return;

        $form.avatar = event.target.files?.[0] ?? null;
        avatarPreview = $form.avatar instanceof File
            ? URL.createObjectURL($form.avatar)
            : avatar;
    };

    const logout = () => {
        router.post(internal ? "/member-logout" : "/oauth/logout", {}, {
            preserveScroll: false,
            onSuccess: () => router.visit("/"),
        });
    };

    const inputClass = "[[data-public-theme=light]_&]:!bg-white [[data-public-theme=light]_&]:!border [[data-public-theme=light]_&]:!border-blue-night/15";
</script>

<Meta meta={{ title: `Perfil de ${nickname}` }} />
<Layout {flash} {oauth} {onair} {stream} {pageUrl} publicThemeEnabled>
    <section class="public-page-background min-h-[70vh] bg-blue-night pb-20 pt-3 sm:pt-5">
        <div class="container-page mx-auto max-w-3xl">
            {#if profile}
                <!-- Top Header -->
                <header class="flex items-center justify-between gap-4 border-b border-blue-skywave/20 pb-4 [[data-public-theme=light]_&]:border-blue-night/10">
                    <h1 class={[
                        "font-noto-sans text-2xl font-black tracking-tight text-suspense-aurora sm:text-3xl",
                        themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                    ]}>
                        Minha conta
                    </h1>

                    <Tooltip position="left">
                        <button
                            type="button"
                            aria-label="Sair da conta"
                            class={[
                                "flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-full text-suspense-aurora/75 transition hover:text-orange-citric focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                                publicAnimations.iconButtonInteractive,
                                themeClass("text", "blue-night/70", { theme: "light" }),
                            ]}
                            on:click={logout}
                        >
                            <MaskIcon icon="/svg/logout.svg" class="size-5 shrink-0" />
                        </button>
                        <span slot="content">Sair da conta</span>
                    </Tooltip>
                </header>

                <!-- Tabs -->
                <nav class="mt-4 flex flex-wrap items-center gap-2 border-b border-blue-skywave/20 pb-4 [[data-public-theme=light]_&]:border-blue-night/10" aria-label="Seções da conta">
                    <button
                        type="button"
                        class={[
                            "cursor-pointer rounded-full px-4 py-1.5 font-noto-sans text-xs font-extrabold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                            publicAnimations.buttonInteractive,
                            activeTab === "profile"
                                ? "bg-orange-citric text-blue-night"
                                : "border border-blue-skywave/25 bg-blue-night/35 text-suspense-aurora/85 hover:border-orange-citric hover:text-orange-citric [[data-public-theme=light]_&]:border-blue-night/15 [[data-public-theme=light]_&]:bg-neutral-white [[data-public-theme=light]_&]:text-blue-night",
                        ]}
                        on:click={() => activeTab = "profile"}
                    >
                        Perfil
                    </button>

                    <button
                        type="button"
                        class={[
                            "cursor-pointer rounded-full px-4 py-1.5 font-noto-sans text-xs font-extrabold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                            publicAnimations.buttonInteractive,
                            activeTab === "badges"
                                ? "bg-orange-citric text-blue-night"
                                : "border border-blue-skywave/25 bg-blue-night/35 text-suspense-aurora/85 hover:border-orange-citric hover:text-orange-citric [[data-public-theme=light]_&]:border-blue-night/15 [[data-public-theme=light]_&]:bg-neutral-white [[data-public-theme=light]_&]:text-blue-night",
                        ]}
                        on:click={() => activeTab = "badges"}
                    >
                        Meus emblemas ({badges.length})
                    </button>

                    {#if showAnimesTab}
                        <button
                            type="button"
                            class={[
                                "cursor-pointer rounded-full px-4 py-1.5 font-noto-sans text-xs font-extrabold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric",
                                publicAnimations.buttonInteractive,
                                activeTab === "animes"
                                    ? "bg-orange-citric text-blue-night"
                                    : "border border-blue-skywave/25 bg-blue-night/35 text-suspense-aurora/85 hover:border-orange-citric hover:text-orange-citric [[data-public-theme=light]_&]:border-blue-night/15 [[data-public-theme=light]_&]:bg-neutral-white [[data-public-theme=light]_&]:text-blue-night",
                            ]}
                            on:click={() => activeTab = "animes"}
                        >
                            {internal ? "Meus três animes favoritos" : "Meu anime favorito"}
                        </button>
                    {/if}
                </nav>

                <!-- Tab Content -->
                {#if activeTab === "profile"}
                    <form class="mt-6 space-y-7" on:submit|preventDefault={submit}>
                        <!-- Avatar Section -->
                        <section>
                            <div class="mb-4 flex items-center gap-2">
                                <span class="h-3.5 w-1 rounded-full bg-orange-amber" aria-hidden="true"></span>
                                <h2 class={[
                                    "font-noto-sans text-xs font-black uppercase tracking-wider text-suspense-aurora/80",
                                    themeClass("text", "blue-night/70", { theme: "light" }),
                                ]}>
                                    Avatar
                                </h2>
                            </div>

                            <div class="flex items-center gap-5">
                                <div class="size-20 shrink-0 overflow-hidden rounded-full border-2 border-neutral-gray bg-suspense-aurora shadow-md shadow-blue-night/30 [[data-public-theme=light]_&]:bg-neutral-light">
                                    <img
                                        src={avatarPreview}
                                        alt={nickname}
                                        class="h-full w-full scale-125 object-cover object-top"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    {#if internal}
                                        <label
                                            for="member-avatar"
                                            class={[
                                                "inline-flex cursor-pointer items-center justify-center rounded-md bg-orange-citric px-5 py-2 font-noto-sans text-xs font-black uppercase italic text-blue-night transition hover:brightness-105 focus-within:ring-2 focus-within:ring-orange-citric",
                                                publicAnimations.buttonInteractive,
                                            ]}
                                        >
                                            Alterar foto
                                            <input
                                                id="member-avatar"
                                                name="avatar"
                                                type="file"
                                                accept="image/*"
                                                class="sr-only"
                                                on:change={changeAvatar}
                                            />
                                        </label>
                                        <p class={[
                                            "font-noto-sans text-xs text-suspense-aurora/60",
                                            themeClass("text", "blue-night/60", { theme: "light" }),
                                        ]}>
                                            Membro interno
                                        </p>
                                    {:else}
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            class={publicAnimations.buttonInteractive}
                                            on:click={syncProvider}
                                        >
                                            <img
                                                src={providerIcon}
                                                alt=""
                                                aria-hidden="true"
                                                class="w-5 shrink-0 filter-suspense-aurora"
                                            />
                                            Ressincronizar ({providerLabel})
                                        </Button>
                                    {/if}
                                </div>
                            </div>
                        </section>

                        <!-- Personal Data Section -->
                        <section>
                            <div class="mb-5 flex items-center gap-2">
                                <span class="h-3.5 w-1 rounded-full bg-orange-amber" aria-hidden="true"></span>
                                <h2 class={[
                                    "font-noto-sans text-xs font-black uppercase tracking-wider text-suspense-aurora/80",
                                    themeClass("text", "blue-night/70", { theme: "light" }),
                                ]}>
                                    Dados pessoais
                                </h2>
                            </div>

                            <div class="flex flex-col gap-5">
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        for="profile-nickname"
                                        label="Apelido"
                                        labelVariant="dark"
                                        spacing="none"
                                        error={$form.errors.nickname}
                                        required
                                    >
                                        <TextInput
                                            id="profile-nickname"
                                            name="nickname"
                                            variant="profile"
                                            class={inputClass}
                                            bind:value={$form.nickname}
                                            error={$form.errors.nickname}
                                            required
                                        />
                                    </FormField>

                                    <FormField
                                        for="profile-birth-date"
                                        label="Data de nascimento"
                                        labelVariant="dark"
                                        spacing="none"
                                        error={$form.errors.birth_date}
                                        required
                                    >
                                        <TextInput
                                            id="profile-birth-date"
                                            name="birth_date"
                                            type="date"
                                            variant="profile"
                                            class={inputClass}
                                            bind:value={$form.birth_date}
                                            error={$form.errors.birth_date}
                                            required
                                        />
                                    </FormField>
                                </div>

                                <FormField
                                    for="profile-email"
                                    label="E-mail"
                                    labelVariant="dark"
                                    spacing="none"
                                    error={$form.errors.email}
                                    required
                                >
                                    <TextInput
                                        id="profile-email"
                                        name="email"
                                        type="email"
                                        variant="profile"
                                        class={inputClass}
                                        bind:value={$form.email}
                                        error={$form.errors.email}
                                        placeholder="seu@email.com"
                                        required
                                    />
                                </FormField>

                                {#if internal}
                                    <FormField
                                        for="member-bio"
                                        label="Bio"
                                        labelVariant="dark"
                                        spacing="none"
                                        error={$form.errors.bio}
                                    >
                                        <TextArea
                                            id="member-bio"
                                            name="bio"
                                            variant="profile"
                                            resize="none"
                                            rows="4"
                                            class={inputClass}
                                            bind:value={$form.bio}
                                            error={$form.errors.bio}
                                            maxlength="500"
                                            placeholder="Conte um pouco sobre você..."
                                        />
                                    </FormField>

                                    <div class="grid gap-4 sm:grid-cols-3">
                                        <FormField
                                            for="member-city"
                                            label="Cidade"
                                            labelVariant="dark"
                                            spacing="none"
                                            error={$form.errors.city}
                                            required
                                        >
                                            <TextInput
                                                id="member-city"
                                                name="city"
                                                variant="profile"
                                                class={inputClass}
                                                bind:value={$form.city}
                                                error={$form.errors.city}
                                                required
                                            />
                                        </FormField>

                                        <FormField
                                            for="member-state"
                                            label="Estado"
                                            labelVariant="dark"
                                            spacing="none"
                                            error={$form.errors.state}
                                            required
                                        >
                                            <TextInput
                                                id="member-state"
                                                name="state"
                                                variant="profile"
                                                class={inputClass}
                                                bind:value={$form.state}
                                                error={$form.errors.state}
                                                required
                                            />
                                        </FormField>

                                        <FormField
                                            for="member-country"
                                            label="País"
                                            labelVariant="dark"
                                            spacing="none"
                                            error={$form.errors.country}
                                            required
                                        >
                                            <TextInput
                                                id="member-country"
                                                name="country"
                                                variant="profile"
                                                class={inputClass}
                                                bind:value={$form.country}
                                                error={$form.errors.country}
                                                required
                                            />
                                        </FormField>
                                    </div>
                                {:else}
                                    <FormField
                                        for="oauth-address"
                                        label="Cidade e estado"
                                        labelVariant="dark"
                                        spacing="none"
                                        error={$form.errors.address}
                                        required
                                    >
                                        <TextInput
                                            id="oauth-address"
                                            name="address"
                                            variant="profile"
                                            class={inputClass}
                                            bind:value={$form.address}
                                            error={$form.errors.address}
                                            placeholder="Ex.: Salto - SP"
                                            required
                                        />
                                    </FormField>
                                {/if}
                            </div>
                        </section>

                        <!-- Connected Accounts Section -->
                        <section>
                            <div class="mb-4 flex items-center gap-2">
                                <span class="h-3.5 w-1 rounded-full bg-orange-amber" aria-hidden="true"></span>
                                <h2 class={[
                                    "font-noto-sans text-xs font-black uppercase tracking-wider text-suspense-aurora/80",
                                    themeClass("text", "blue-night/70", { theme: "light" }),
                                ]}>
                                    Contas conectadas
                                </h2>
                            </div>

                            <div class="flex items-center justify-between gap-4 rounded-md border border-blue-skywave/25 bg-blue-night/35 px-4 py-3.5 [[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:bg-neutral-light">
                                <div class="flex min-w-0 items-center gap-3">
                                    {#if internal}
                                        <MaskIcon
                                            icon="/svg/profile.svg"
                                            class={[
                                                "size-5 shrink-0 text-orange-morning",
                                                themeClass("text", "orange-amber", { fixed: true, theme: "light" }),
                                            ]}
                                        />
                                    {:else}
                                        <img
                                            src={providerIcon}
                                            alt=""
                                            aria-hidden="true"
                                            class="size-5 shrink-0 filter-suspense-aurora [[data-public-theme=light]_&]:filter-blue-night"
                                        />
                                    {/if}

                                    <div class="min-w-0">
                                        <p class={[
                                            "truncate font-noto-sans text-sm font-extrabold text-suspense-aurora",
                                            themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                                        ]}>
                                            {internal ? "Conta Akiba" : providerLabel}
                                        </p>
                                        <p class={[
                                            "truncate font-noto-sans text-xs font-semibold text-suspense-aurora/60",
                                            themeClass("text", "blue-night/60", { theme: "light" }),
                                        ]}>
                                            {profile?.email || "E-mail não informado"}
                                        </p>
                                    </div>
                                </div>

                                <span class="shrink-0 font-noto-sans text-xs font-black text-orange-morning [[data-public-theme=light]_&]:text-orange-amber">
                                    Conectada
                                </span>
                            </div>
                        </section>

                        <div class="flex flex-wrap items-center justify-end border-t border-blue-skywave/20 pt-5 [[data-public-theme=light]_&]:border-blue-night/10">
                            <Button
                                type="submit"
                                shape="pill"
                                loading={$form.processing}
                                disabled={$form.processing}
                                class={publicAnimations.buttonInteractive}
                            >
                                Salvar perfil
                            </Button>
                        </div>
                    </form>
                {:else if activeTab === "badges"}
                    <section class="mt-8">
                        <div class="mb-5 flex items-center gap-2">
                            <span class="h-3.5 w-1 rounded-full bg-orange-amber" aria-hidden="true"></span>
                            <h2 class={[
                                "font-noto-sans text-xs font-black uppercase tracking-wider text-suspense-aurora/80",
                                themeClass("text", "blue-night/70", { theme: "light" }),
                            ]}>
                                Meus emblemas ({badges.length})
                            </h2>
                        </div>

                        {#if badges.length > 0}
                            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {#each badges as badge (badge.uuid)}
                                    <li class="flex flex-col items-center rounded-md border border-blue-skywave/25 bg-blue-night/35 p-4 text-center [[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:bg-neutral-light">
                                        <div class="flex size-16 items-center justify-center overflow-hidden rounded-md">
                                            {#if badge.image}
                                                <img
                                                    src={badge.image}
                                                    alt={badge.name}
                                                    class="h-full w-full object-contain"
                                                    width="64"
                                                    height="64"
                                                />
                                            {:else}
                                                <div class="flex h-full w-full items-center justify-center rounded-md bg-orange-amber font-noto-sans text-2xl font-black italic text-blue-night">
                                                    ★
                                                </div>
                                            {/if}
                                        </div>
                                        <p class={[
                                            "mt-2 font-noto-sans text-xs font-bold leading-tight text-suspense-aurora",
                                            themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                                        ]}>
                                            {badge.name}
                                        </p>
                                    </li>
                                {/each}
                            </ul>
                        {:else}
                            <div class="flex min-h-40 flex-col items-center justify-center rounded-md border border-dashed border-blue-skywave/25 px-4 py-8 text-center [[data-public-theme=light]_&]:border-blue-night/15">
                                <span class="font-noto-sans text-2xl font-black italic text-orange-amber">★</span>
                                <p class={[
                                    "mt-2 font-noto-sans text-sm font-semibold text-suspense-aurora/65",
                                    themeClass("text", "blue-night/65", { theme: "light" }),
                                ]}>
                                    Nenhum emblema conquistado ainda.
                                </p>
                            </div>
                        {/if}
                    </section>
                {:else if activeTab === "animes" && showAnimesTab}
                    <section class="mt-8">
                        <div class="mb-5 flex items-center gap-2">
                            <span class="h-3.5 w-1 rounded-full bg-orange-amber" aria-hidden="true"></span>
                            <h2 class={[
                                "font-noto-sans text-xs font-black uppercase tracking-wider text-suspense-aurora/80",
                                themeClass("text", "blue-night/70", { theme: "light" }),
                            ]}>
                                {internal ? "Meu top 3 de animes" : "Meu anime favorito"}
                            </h2>
                        </div>

                        {#if internal}
                            <div class="grid gap-3">
                                {#each selectedTopAnimes as anime (anime.position)}
                                    <div class="flex items-center gap-4 rounded-md border border-blue-skywave/25 bg-blue-night/35 p-3 [[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:bg-neutral-light">
                                        <div class="relative h-20 w-16 shrink-0 overflow-hidden rounded-md">
                                            <img
                                                src={resolvePlaceholderImage(anime.image, "placeholder")}
                                                alt={anime.name}
                                                class={`h-full w-full object-cover object-top ${publicAnimations.imageZoom}`}
                                            />
                                            <span class="absolute left-1 top-1 flex size-5 items-center justify-center rounded-sm bg-orange-amber font-noto-sans text-[0.65rem] font-black italic text-blue-night">
                                                {anime.position}
                                            </span>
                                        </div>
                                        <p class={[
                                            "line-clamp-2 min-w-0 font-noto-sans text-sm font-black uppercase italic leading-tight text-suspense-aurora",
                                            themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                                        ]}>
                                            {anime.name}
                                        </p>
                                    </div>
                                {/each}
                            </div>
                        {:else if $form.top_anime?.name && !editingFavoriteAnime}
                            <div class="flex items-center gap-4 rounded-md border border-blue-skywave/25 bg-blue-night/35 p-4 [[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:bg-neutral-light">
                                <div class="h-28 w-22 shrink-0 overflow-hidden rounded-md">
                                    <img
                                        src={resolvePlaceholderImage($form.top_anime.image, "placeholder")}
                                        alt={$form.top_anime.name}
                                        class="h-full w-full object-cover object-top"
                                    />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class={[
                                        "line-clamp-3 font-noto-sans text-base font-black uppercase italic leading-tight text-suspense-aurora",
                                        themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                                    ]}>
                                        {$form.top_anime.name}
                                    </p>
                                    <button
                                        type="button"
                                        class={`mt-3 cursor-pointer rounded-full border border-orange-citric/50 px-3.5 py-1 font-noto-sans text-xs font-black uppercase italic text-orange-citric transition hover:bg-orange-citric hover:text-blue-night focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric ${publicAnimations.buttonInteractive}`}
                                        on:click={() => editingFavoriteAnime = true}
                                    >
                                        Trocar
                                    </button>
                                </div>
                            </div>
                        {:else}
                            <div class="grid gap-3">
                                <label for="profile-top-anime" class="sr-only">Buscar anime favorito</label>
                                <input
                                    id="profile-top-anime"
                                    type="search"
                                    bind:value={topAnimeQuery}
                                    on:keydown={handleTopAnimeKeydown}
                                    placeholder="Busque seu anime favorito"
                                    class="h-11 rounded-md border border-blue-skywave/25 bg-blue-night/35 px-3.5 font-noto-sans text-sm font-bold text-suspense-aurora outline-none placeholder:text-suspense-aurora/50 focus:border-orange-citric focus:ring-2 focus:ring-orange-citric/30 [[data-public-theme=light]_&]:border-blue-night/15 [[data-public-theme=light]_&]:bg-white [[data-public-theme=light]_&]:text-blue-night [[data-public-theme=light]_&]:placeholder:text-blue-night/50"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    shape="pill"
                                    loading={topAnimeSearching}
                                    class={publicAnimations.buttonInteractive}
                                    on:click={searchTopAnime}
                                >
                                    Buscar anime
                                </Button>
                            </div>

                            {#if topAnimeSearchError}
                                <p class="mt-2 font-noto-sans text-xs font-bold text-red-crimson">{topAnimeSearchError}</p>
                            {:else if topAnimeSearched && !topAnimeResults.length}
                                <p class={[
                                    "mt-2 font-noto-sans text-xs font-semibold text-suspense-aurora/70",
                                    themeClass("text", "blue-night/70", { theme: "light" }),
                                ]}>
                                    {topAnimeApiAvailable
                                        ? "Nenhum anime encontrado para essa busca."
                                        : "A busca por animes está passando por problemas e já já irá ser arrumada."}
                                </p>
                            {/if}

                            {#if topAnimeResults.length}
                                <div class="mt-3 grid max-h-72 gap-2 overflow-y-auto pr-1">
                                    {#each topAnimeResults as anime}
                                        <button
                                            type="button"
                                            class={`group flex cursor-pointer items-center gap-3 overflow-hidden rounded-md border border-blue-skywave/25 bg-blue-night/35 p-2 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-orange-citric ${publicAnimations.cardInteractive} [[data-public-theme=light]_&]:border-blue-night/10 [[data-public-theme=light]_&]:bg-neutral-light`}
                                            on:click={() => selectTopAnime(anime)}
                                        >
                                            <div class="size-13 shrink-0 overflow-hidden rounded-md">
                                                <img
                                                    src={resolvePlaceholderImage(anime.image, "placeholder")}
                                                    alt={anime.name}
                                                    class={`h-full w-full object-cover object-top ${publicAnimations.imageZoom}`}
                                                />
                                            </div>
                                            <span class={[
                                                "line-clamp-2 font-noto-sans text-xs font-black uppercase italic leading-tight text-suspense-aurora",
                                                themeClass("text", "blue-night", { fixed: true, theme: "light" }),
                                            ]}>
                                                {anime.name}
                                            </span>
                                        </button>
                                    {/each}
                                </div>
                            {/if}
                        {/if}
                    </section>
                {/if}
            {:else}
                <div class="py-12 text-center">
                    <p class={[
                        "font-noto-sans text-sm font-semibold text-suspense-aurora/75",
                        themeClass("text", "blue-night/75", { theme: "light" }),
                    ]}>
                        Você não tem permissão para editar este perfil.
                    </p>
                </div>
            {/if}
        </div>
    </section>
</Layout>
