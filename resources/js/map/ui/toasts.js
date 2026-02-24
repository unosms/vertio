export async function showToast(showAlert, message, options = {}) {
    if (typeof showAlert !== "function") {
        return;
    }
    await showAlert(message, options);
}

