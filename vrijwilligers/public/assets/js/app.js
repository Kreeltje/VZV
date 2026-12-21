// Algemene hulpjes: meldingen (toast), formulieren opslaan en verwijderen met bevestiging.

// Tekst veilig in HTML zetten
function escapeHtml(tekst) {
    const div = document.createElement('div');
    div.textContent = tekst ?? '';
    return div.innerHTML;
}

function showToast(message, title = 'Gelukt', type = 'success') {

    document.getElementById('appToastTitle').textContent = title;
    document.getElementById('appToastBody').textContent = message;

    const header = document.getElementById('appToastHeader');
    const body = document.getElementById('appToastBody');

    header.className = 'toast-header text-white ' + (type === 'error' ? 'bg-danger' : 'bg-success');
    body.className = 'toast-body';

    bootstrap.Toast.getOrCreateInstance(document.getElementById('appToast')).show();
}

// POST naar een API-script; geeft het JSON-antwoord terug, of null na een (getoonde) fout
async function apiPost(endpoint, body) {

    let response;
    try {
        response = await fetch(endpoint, { method: 'POST', body });
    } catch {
        showToast('Geen verbinding. Probeer het opnieuw.', 'Fout', 'error');
        return null;
    }

    if (response.status === 401) {
        window.location = 'login.php';
        return null;
    }

    let result = null;
    try { result = await response.json(); } catch { /* geen JSON */ }

    if (!response.ok || !result) {
        showToast('Er ging iets mis op de server.', 'Fout', 'error');
        return null;
    }

    if (!result.success) {
        showToast(result.message || 'Dat is niet gelukt.', 'Fout', 'error');
        return null;
    }

    return result;
}

function saveForm(formId, endpoint, successMessage) {

    const form = document.getElementById(formId);

    form.addEventListener('submit', async function (e) {

        e.preventDefault();

        const knop = form.querySelector('button[type="submit"], button:not([type])');
        if (knop) knop.disabled = true;

        const result = await apiPost(endpoint, new FormData(form));

        if (knop) knop.disabled = false;
        if (!result) return;

        showToast(successMessage);

        if (result.redirect) {
            setTimeout(() => { window.location = result.redirect; }, 600);
        }
    });
}

function deleteItem(endpoint, id, message, redirectUrl) {

    document.getElementById('confirmDeleteMessage').textContent = message;

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('confirmModal'));
    modal.show();

    document.getElementById('confirmDeleteButton').onclick = async function () {

        modal.hide();

        const body = new FormData();
        body.append('id', id);

        const result = await apiPost(endpoint, body);
        if (!result) return;

        if (redirectUrl) {
            window.location = redirectUrl;
        }
    };
}
