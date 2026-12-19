  </section>

        <footer class="footer">
            <p>د اسنادو مدیریت سیستم © <?= date('Y') ?></p>
            <p>ټول حقوق خوندي دي.</p>
        </footer>

    </main>

</div>
<dialog id="archiveConfirmDialog"
        class="archive-dialog"
        dir="rtl"
        aria-labelledby="archiveDialogTitle">

    <div class="archive-modal">

        <div class="archive-modal-icon"
             id="archiveModalIcon">

            📁

        </div>

        <h2 id="archiveDialogTitle"></h2>

        <p id="archiveDialogMessage"></p>

        <div id="archiveDialogDocument"
             class="archive-modal-document">
        </div>

        <small id="archiveDialogNote"></small>

        <div class="archive-modal-actions">

            <button type="button"
                    id="archiveCancelButton"
                    class="archive-cancel-button"
                    autofocus>

                لغوه کول

            </button>

            <button type="button"
                    id="archiveConfirmButton"
                    class="archive-confirm-button">

                تأیید

            </button>

        </div>

    </div>

</dialog>
<script src="<?= BASE_URL ?>/assets/js/admin.js"></script>


</body>
</html>