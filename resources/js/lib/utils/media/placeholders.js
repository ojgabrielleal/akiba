export const placeholderImages = {
    avatar: "/img/placeholders/avatar.webp",
    avatarFemale: "/img/placeholders/avatar-female.webp",
    avatarMale: "/img/placeholders/avatar-male.webp",
    placeholder: "/img/placeholders/placeholder.webp",
    program: "/img/placeholders/program.webp",
};

export const resolvePlaceholderImage = (image, placeholder = "avatar", gender = null) => {
    const avatarPlaceholders = [
        placeholderImages.avatar,
        placeholderImages.avatarFemale,
        placeholderImages.avatarMale,
    ];

    if (placeholder === "avatar" && (!image || avatarPlaceholders.includes(image))) {
        if (gender === "male") return placeholderImages.avatarMale;
        if (gender === "female") return placeholderImages.avatarFemale;

        return placeholderImages.avatar;
    }

    return image || placeholderImages[placeholder] || placeholderImages.avatar;
};

export const resolveSongCoverThumbnail = (cover, size = 200) => {
    const resolved = resolvePlaceholderImage(cover, "placeholder");
    if (typeof resolved !== "string" || !resolved.includes("mzstatic.com")) {
        return resolved;
    }

    return resolved.replace(/\/\d+x\d+bb(?=\.(?:jpg|jpeg|webp|png)(?:$|\?))/i, `/${size}x${size}bb`);
};
