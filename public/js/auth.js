// auth.js — Login page logic (fetches from PHP backend)

document.addEventListener("DOMContentLoaded", () => {
  const loginForm = document.getElementById("loginForm");
  if (!loginForm) return;

  loginForm.addEventListener("submit", async (e) => {
    e.preventDefault();

    const username = document.getElementById("loginUser").value.trim();
    const password = document.getElementById("loginPass").value;
    const submitBtn = loginForm.querySelector('button[type="submit"]');

    const notify = (msg, type = "error") => {
      if (typeof window.showToast === "function") window.showToast(msg, type);
      else if (typeof window.showLingkodToast === "function") window.showLingkodToast(msg, type);
    };

    if (!username || !password) {
      notify("Please enter both username and password.", "warning");
      return;
    }

    // Disable button to prevent double-submit
    if (typeof window.setButtonLoading === "function") {
      window.setButtonLoading(submitBtn, true, "Logging in...");
    } else {
      submitBtn.disabled = true;
      submitBtn.textContent = "Logging in…";
    }

    let redirected = false;
    try {
      const res = await fetch(`${API_BASE}/auth.php`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: "login", username, password }),
      });

      let data;
      try {
        data = await res.json();
      } catch (parseErr) {
        console.error('Failed to parse JSON response:', parseErr);
        notify(`Server error (${res.status}). Check browser console for details.`, "error");
        return;
      }

      if (data.success) {
        redirected = true;
        if (data.role === "admin") {
          window.location.href = "/sdn/pages/admin-dashboard.php";
        } else {
          window.location.href = "/sdn/pages/staff-dashboard.php";
        }
      } else {
        notify(`Access Denied: ${data.message || "Invalid credentials."}`, "error");
      }
    } catch (err) {
      console.error('Fetch error:', err);
      notify("Network error — unable to reach the authentication server.", "error");
    } finally {
      if (!redirected) {
        if (typeof window.setButtonLoading === "function") {
          window.setButtonLoading(submitBtn, false);
        } else {
          submitBtn.disabled = false;
          submitBtn.textContent = "Secure Login";
        }
      }
    }
  });
});
