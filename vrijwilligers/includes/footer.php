        </main>

    </div>

</div>

<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="appToast" class="toast" role="alert" aria-live="polite">
        <div class="toast-header" id="appToastHeader">
            <strong class="me-auto" id="appToastTitle">Melding</strong>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Sluiten"></button>
        </div>
        <div class="toast-body" id="appToastBody"></div>
    </div>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Verwijderen</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Sluiten"></button>
            </div>
            <div class="modal-body">
                <p id="confirmDeleteMessage" class="mb-0">Weet je het zeker?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuleren</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteButton">Verwijderen</button>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/jquery-3.7.1.min.js"></script>
<script src="assets/vendor/datatables/datatables.min.js"></script>
<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js?v=3"></script>
<script src="assets/js/assignments.js?v=5"></script>
