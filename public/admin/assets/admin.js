// Sun Reef Rentals admin: small helpers, no libraries.
document.addEventListener('DOMContentLoaded', () => {
    // <form data-confirm="Remove this?">: ask before submitting.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    // Vehicle photo: show the chosen file in place of the current photo before saving.
    document.querySelectorAll('img[data-preview-for]').forEach((img) => {
        const input = document.getElementById(img.dataset.previewFor);
        if (!input) return;
        input.addEventListener('change', () => {
            const file = input.files[0];
            if (!file || !file.type.startsWith('image/')) return;
            const reader = new FileReader();
            reader.onload = () => { img.src = reader.result; };
            reader.readAsDataURL(file);
            const label = input.closest('label');
            if (label && label.firstChild) label.firstChild.textContent = file.name + ' ';
        });
    });
});
