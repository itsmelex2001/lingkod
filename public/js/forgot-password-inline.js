// forgot-password-inline.js
function forgotNotify(msg, type = 'info') {
    if (typeof window.showToast === 'function') window.showToast(msg, type);
    else if (typeof window.showLingkodToast === 'function') window.showLingkodToast(msg, type);
}

async function requestCode() {
    const user = document.getElementById('recUser').value;
    const mobile = document.getElementById('recMobile').value;
    if (!user || !mobile) {
        forgotNotify('Please enter both username and mobile number.', 'warning');
        return;
    }

    try {
        const res = await fetch('/sdn/api/recover.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'request_code', username: user, mobile: mobile })
        });
        const result = await res.json();
        if (result.success) {
            forgotNotify(result.message, 'success');
            document.getElementById('step1').style.display = 'none';
            document.getElementById('step2').style.display = 'block';
        } else {
            forgotNotify(result.message || 'Unable to send recovery code.', 'error');
        }
    } catch (e) {
        forgotNotify('Error connecting to server.', 'error');
    }
}

async function resetPassword() {
    const user = document.getElementById('recUser').value;
    const code = document.getElementById('recCode').value;
    const pass = document.getElementById('recPass').value;
    if (!code || !pass) {
        forgotNotify('Please enter the code and your new password.', 'warning');
        return;
    }

    try {
        const res = await fetch('/sdn/api/recover.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'reset_password', username: user, code: code, new_password: pass })
        });
        const result = await res.json();
        if (result.success) {
            forgotNotify(result.message, 'success');
            window.location.href = '/sdn/pages/login.php';
        } else {
            forgotNotify(result.message || 'Unable to reset password.', 'error');
        }
    } catch (e) {
        forgotNotify('Error connecting to server.', 'error');
    }
}
