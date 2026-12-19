(function () {

    "use strict";

    function initializePrintSelection() {

        const selectAll = document.getElementById(
            "selectAllLetters"
        );

        const printButton = document.getElementById(
            "printSelectedBtn"
        );

        const counter = document.getElementById(
            "selectedPrintCount"
        );

        const checkboxes = Array.from(
            document.querySelectorAll(
                ".letter-print-checkbox"
            )
        );

        if (!selectAll || !printButton || !counter) {

            console.error(
                "DDCMS: Print selection elements not found."
            );

            return;
        }

        function getSelectedIds() {

            return checkboxes
                .filter(item => item.checked)
                .map(item => item.value);
        }

        function updateSelection() {

            const ids = getSelectedIds();

            const count = ids.length;

            counter.textContent =
                count + " مکتوبونه انتخاب شوي";

            printButton.disabled = count === 0;

            selectAll.checked =
                checkboxes.length > 0 &&
                count === checkboxes.length;

            selectAll.indeterminate =
                count > 0 &&
                count < checkboxes.length;

            selectAll.disabled =
                checkboxes.length === 0;

            checkboxes.forEach(item => {

                const row = item.closest("tr");

                if (row) {

                    row.classList.toggle(
                        "print-selected-row",
                        item.checked
                    );
                }
            });
        }

        // Select all letters

        selectAll.addEventListener("change", function () {

            checkboxes.forEach(item => {

                item.checked = this.checked;

            });

            updateSelection();

        });

        // Select individual letters

        checkboxes.forEach(item => {

            item.addEventListener(
                "change",
                updateSelection
            );

        });

        // Print selected letters

        printButton.addEventListener("click", function () {

            const ids = getSelectedIds();

            if (ids.length === 0) {

                alert("لومړی مکتوبونه انتخاب کړئ.");

                return;
            }

            const url = new URL(
                "print.php",
                window.location.href
            );

            url.searchParams.set("mode", "selected");

            ids.forEach(id => {

                url.searchParams.append("ids[]", id);

            });

            window.location.href = url.toString();

        });

        updateSelection();

        console.log(
            "DDCMS: Print selection initialized successfully."
        );

    }

    if (document.readyState === "loading") {

        document.addEventListener(
            "DOMContentLoaded",
            initializePrintSelection
        );

    } else {

        initializePrintSelection();

    }

})();