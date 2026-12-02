'use strict';

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

const photos = document.getElementById('photos');
const preview = document.getElementById('photo-preview');
let previewUrls = [];

photos?.addEventListener('change', () => {
    previewUrls.forEach((url) => URL.revokeObjectURL(url));
    previewUrls = [];
    preview.replaceChildren();

    const files = Array.from(photos.files);
    const limit = Number(photos.dataset.photoLimit);
    const photoBytes = Number(photos.dataset.photoBytes);
    const requestBytes = Number(photos.dataset.requestBytes);
    let error = '';
    if (files.length > limit) {
        error = `Pilih maksimal ${limit} foto.`;
    } else if (files.some((file) => file.size > photoBytes)) {
        error = 'Ada foto yang melebihi batas ukuran per file.';
    } else if (requestBytes > 0 && files.reduce((total, file) => total + file.size, 0) >= requestBytes) {
        error = 'Ukuran foto memenuhi atau melebihi batas total formulir. Unggah bertahap.';
    }
    photos.setCustomValidity(error);
    preview.hidden = !photos.validity.valid || files.length === 0;
    if (preview.hidden) {
        photos.reportValidity();
        return;
    }

    files.forEach((file) => {
        const url = URL.createObjectURL(file);
        previewUrls.push(url);
        const item = document.createElement('li');
        const image = document.createElement('img');
        image.src = url;
        image.alt = file.name;
        const name = document.createElement('span');
        name.textContent = file.name;
        item.append(image, name);
        preview.append(item);
    });
});
