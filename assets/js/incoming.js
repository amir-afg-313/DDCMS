document.addEventListener("DOMContentLoaded", () => {

    const form = document.getElementById("incomingForm");

    if (!form) {
        return;
    }

    const imageInput =
        document.getElementById("incomingImage");

    const imagePreview =
        document.getElementById("incomingImagePreview");

    const removeImage =
        document.getElementById("removeIncomingImage");

    const pdfInput =
        document.getElementById("incomingPdf");

    const pdfPreview =
        document.getElementById("incomingPdfPreview");

    const removePdf =
        document.getElementById("removeIncomingPdf");

    const submitButton =
        document.getElementById("incomingSubmit");

    let imageUrl = null;

    function clearImage() {

        if (imageUrl) {

            URL.revokeObjectURL(imageUrl);

            imageUrl = null;
        }

        imageInput.value = "";

        imagePreview.removeAttribute("src");

        imagePreview.hidden = true;

        removeImage.hidden = true;
    }

    function clearPdf() {

        pdfInput.value = "";

        pdfPreview.textContent = "";

        pdfPreview.hidden = true;

        removePdf.hidden = true;
    }

    // Image preview

    imageInput.addEventListener("change", () => {

        const file = imageInput.files[0];

        if (!file) {

            clearImage();

            return;
        }

        const allowed = [
            "image/jpeg",
            "image/png"
        ];

        if (!allowed.includes(file.type)) {

            alert("یوازې JPG او PNG عکسونه انتخاب کړئ.");

            clearImage();

            return;
        }

        if (file.size > 10 * 1024 * 1024) {

            alert("د عکس اندازه باید له 10 MB زیاته نه وي.");

            clearImage();

            return;
        }

        if (imageUrl) {

            URL.revokeObjectURL(imageUrl);
        }

        imageUrl = URL.createObjectURL(file);

        imagePreview.src = imageUrl;

        imagePreview.hidden = false;

        removeImage.hidden = false;
    });

    removeImage.addEventListener("click", clearImage);


    // PDF preview

    pdfInput.addEventListener("change", () => {

        const file = pdfInput.files[0];

        if (!file) {

            clearPdf();

            return;
        }

        if (file.type !== "application/pdf") {

            alert("یوازې PDF فایل انتخاب کړئ.");

            clearPdf();

            return;
        }

        if (file.size > 50 * 1024 * 1024) {

            alert("د PDF اندازه باید له 50 MB زیاته نه وي.");

            clearPdf();

            return;
        }

        const size = (
            file.size / (1024 * 1024)
        ).toFixed(2);

        pdfPreview.textContent =
            file.name + " — " + size + " MB";

        pdfPreview.hidden = false;

        removePdf.hidden = false;
    });

    removePdf.addEventListener("click", clearPdf);


    // Date validation

    const letterDate =
        form.querySelector('[name="letter_date"]');

    const receivedDate =
        form.querySelector('[name="received_date"]');

    const registrationDate =
        form.querySelector('[name="registration_date"]');

    function validateDates() {

        receivedDate.setCustomValidity("");

        registrationDate.setCustomValidity("");

        if (
            letterDate.value &&
            receivedDate.value &&
            letterDate.value > receivedDate.value
        ) {

            receivedDate.setCustomValidity(
                "د ترلاسه کولو نېټه ناسمه ده."
            );
        }

        if (
            receivedDate.value &&
            registrationDate.value &&
            receivedDate.value > registrationDate.value
        ) {

            registrationDate.setCustomValidity(
                "د ثبت نېټه ناسمه ده."
            );
        }
    }

    [letterDate, receivedDate, registrationDate]
        .forEach(input => {

            input.addEventListener(
                "change",
                validateDates
            );
        });


    // Prevent duplicate submission

    form.addEventListener("submit", event => {

        validateDates();

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

            return;
        }

        if (submitButton.disabled) {

            event.preventDefault();

            return;
        }

        submitButton.disabled = true;

       submitButton.textContent =
    submitButton.dataset.loadingText ||
    "مکتوب ثبتېږي...";
    });

    window.addEventListener("pageshow", () => {

       

       const originalButtonContent = submitButton.innerHTML;
 submitButton.disabled = false;
submitButton.innerHTML = originalButtonContent;
    });

});