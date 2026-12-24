
document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    const form = document.getElementById("decisionForm");

    if (!form) return;


    /* =====================================
       ELEMENTS
    ===================================== */

    const imageInput = document.getElementById("decisionImage");

    const imagePreview = document.getElementById(
        "decisionImagePreview"
    );

    const previewImage = document.getElementById(
        "decisionPreviewImage"
    );

    const imageName = document.getElementById(
        "decisionImageName"
    );

    const removeImage = document.getElementById(
        "removeDecisionImage"
    );

    const pdfInput = document.getElementById("decisionPdf");

    const pdfPreview = document.getElementById(
        "decisionPdfPreview"
    );

    const pdfName = document.getElementById(
        "decisionPdfName"
    );

    const removePdf = document.getElementById(
        "removeDecisionPdf"
    );

    const summary = document.getElementById("summary");

    const summaryCount = document.getElementById(
        "decisionSummaryCount"
    );

    const submitButton = document.getElementById(
        "decisionSubmit"
    );

    const originalButtonContent = submitButton.innerHTML;

    let imageObjectUrl = null;


    /* =====================================
       FILE SIZE FORMATTER
    ===================================== */

    function formatFileSize(bytes) {

        if (bytes < 1024 * 1024) {

            return (bytes / 1024).toFixed(1) + " KB";

        }

        return (bytes / (1024 * 1024)).toFixed(2) + " MB";

    }


    /* =====================================
       CLEAR IMAGE
    ===================================== */

    function clearImage() {

        if (imageObjectUrl) {

            URL.revokeObjectURL(imageObjectUrl);

            imageObjectUrl = null;

        }

        imageInput.value = "";

        previewImage.removeAttribute("src");

        imageName.textContent = "";

        imagePreview.hidden = true;

    }


    /* =====================================
       IMAGE PREVIEW
    ===================================== */

    imageInput.addEventListener("change", function () {

        const file = this.files[0];

        if (!file) {

            clearImage();

            return;

        }

        const allowedTypes = [
            "image/jpeg",
            "image/png"
        ];

        if (!allowedTypes.includes(file.type)) {

            alert("یوازې JPG او PNG عکسونه منل کېږي.");

            clearImage();

            return;

        }

        if (file.size > 10 * 1024 * 1024) {

            alert("د عکس اندازه باید تر 10 MB زیاته نه وي.");

            clearImage();

            return;

        }

        if (imageObjectUrl) {

            URL.revokeObjectURL(imageObjectUrl);

        }

        imageObjectUrl = URL.createObjectURL(file);

        previewImage.src = imageObjectUrl;

        imageName.textContent =
            file.name + " — " + formatFileSize(file.size);

        imagePreview.hidden = false;

    });


    removeImage.addEventListener("click", clearImage);


    /* =====================================
       CLEAR PDF
    ===================================== */

    function clearPdf() {

        pdfInput.value = "";

        pdfName.textContent = "";

        pdfPreview.hidden = true;

    }


    /* =====================================
       PDF PREVIEW
    ===================================== */

    pdfInput.addEventListener("change", function () {

        const file = this.files[0];

        if (!file) {

            clearPdf();

            return;

        }

        if (file.type !== "application/pdf") {

            alert("یوازې PDF فایل منل کېږي.");

            clearPdf();

            return;

        }

        if (file.size > 50 * 1024 * 1024) {

            alert("د PDF اندازه باید تر 50 MB زیاته نه وي.");

            clearPdf();

            return;

        }

        pdfName.textContent =
            file.name + " — " + formatFileSize(file.size);

        pdfPreview.hidden = false;

    });


    removePdf.addEventListener("click", clearPdf);


    /* =====================================
       SUMMARY CHARACTER COUNTER
    ===================================== */

    function updateSummaryCount() {

        const characters = Array.from(summary.value).length;

        const bytes = new TextEncoder()
            .encode(summary.value).length;

        summaryCount.textContent =
            characters.toLocaleString("ps-AF") + " توري";

        if (bytes > 65535) {

            summary.setCustomValidity(
                "د فیصلې لنډیز له ټاکلي حد څخه زیات دی."
            );

            summaryCount.style.color = "#dc2626";

        } else {

            summary.setCustomValidity("");

            summaryCount.style.color = "#64748b";

        }

    }

    summary.addEventListener("input", updateSummaryCount);

    updateSummaryCount();


    /* =====================================
       FORM SUBMISSION
    ===================================== */

    form.addEventListener("submit", function (event) {

        updateSummaryCount();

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

       submitButton.innerHTML =
    '<i class="fa-solid fa-spinner fa-spin"></i> ' +
    (
        submitButton.dataset.loadingText ||
        'فیصله ثبتېږي...'
    );

    });


    /* =====================================
       RESET BUTTON ON BROWSER BACK
    ===================================== */

    window.addEventListener("pageshow", function () {

        submitButton.disabled = false;

        submitButton.innerHTML = originalButtonContent;

    });

});
