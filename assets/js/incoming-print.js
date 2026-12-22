// ========================================
// INCOMING LETTER PRINT SELECTION
// ========================================

document.addEventListener(

    "DOMContentLoaded",

    function () {


        const selectAll =
            document.getElementById(
                "selectAllIncoming"
            );


        const printSelected =
            document.getElementById(
                "printSelectedIncoming"
            );


        const selectedCount =
            document.getElementById(
                "selectedIncomingCount"
            );


        const checkboxes = Array.from(

            document.querySelectorAll(
                ".incoming-letter-checkbox"
            )

        );


        // Required elements

        if (
            !selectAll ||
            !printSelected ||
            !selectedCount
        ) {

            return;
        }


        // =================================
        // UPDATE SELECTION STATE
        // =================================

        function updateSelection() {

            const selected = checkboxes.filter(

                checkbox => checkbox.checked

            );


            selectedCount.textContent =

                selected.length +

                " مکتوبونه انتخاب شوي";


            printSelected.disabled =
                selected.length === 0;


            selectAll.disabled =
                checkboxes.length === 0;


            selectAll.checked =

                checkboxes.length > 0 &&

                selected.length === checkboxes.length;


            selectAll.indeterminate =

                selected.length > 0 &&

                selected.length < checkboxes.length;


            // Highlight selected rows

            checkboxes.forEach(

                checkbox => {

                    const row =
                        checkbox.closest("tr");


                    if (row) {

                        row.classList.toggle(

                            "incoming-selected-row",

                            checkbox.checked

                        );

                    }

                }

            );

        }


        // =================================
        // SELECT ALL
        // =================================

        selectAll.addEventListener(

            "change",

            function () {

                checkboxes.forEach(

                    checkbox => {

                        checkbox.checked =
                            selectAll.checked;

                    }

                );


                updateSelection();

            }

        );


        // =================================
        // INDIVIDUAL SELECTION
        // =================================

        checkboxes.forEach(

            checkbox => {

                checkbox.addEventListener(

                    "change",

                    updateSelection

                );

            }

        );


        // =================================
        // PRINT SELECTED LETTERS
        // =================================

        printSelected.addEventListener(

            "click",

            function () {


                const selectedIds = checkboxes

                    .filter(
                        checkbox => checkbox.checked
                    )

                    .map(
                        checkbox => checkbox.value
                    );


                if (selectedIds.length === 0) {

                    return;

                }


                const url = new URL(

                    "print.php",

                    window.location.href

                );


                url.searchParams.set(

                    "mode",

                    "selected"

                );


                selectedIds.forEach(

                    id => {

                        url.searchParams.append(

                            "ids[]",

                            id

                        );

                    }

                );


                window.location.href =
                    url.toString();

            }

        );


        // Initialize selection

        updateSelection();


        // Restore correct state after back navigation

        window.addEventListener(

            "pageshow",

            updateSelection

        );

    }

);