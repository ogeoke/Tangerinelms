(function () {
    const TAG_BYTES = 16;

    function abToBase64(buf) {
        const bytes = new Uint8Array(buf);
        let binary = "";
        for (let i = 0; i < bytes.byteLength; i++) binary += String.fromCharCode(bytes[i]);
        return btoa(binary);
    }

    async function deriveKeyFromToken(token) {
        const tokenBytes = new TextEncoder().encode(token);
        const digest = await crypto.subtle.digest("SHA-256", tokenBytes);
        return crypto.subtle.importKey("raw", digest, { name: "AES-GCM" }, false, ["encrypt"]);
    }

    async function encryptField(key, plaintext) {
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const encoded = new TextEncoder().encode(plaintext);
        const encryptedBuf = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, encoded);
        const encryptedBytes = new Uint8Array(encryptedBuf);

        const ctBytes = encryptedBytes.slice(0, encryptedBytes.length - TAG_BYTES);
        const tagBytes = encryptedBytes.slice(encryptedBytes.length - TAG_BYTES);

        return {
            ct: abToBase64(ctBytes),
            iv: abToBase64(iv),
            tag: abToBase64(tagBytes)
        };
    }

    function ensureHidden(form, name, value) {
        const prev = form.querySelector('input[name="' + name + '"]');
        if (prev) prev.remove();
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.appendChild(input);
        return input;
    }

    async function handleFormSubmit(form) {
        if (!window.crypto || !window.crypto.subtle) {
            return true;
        }

        const authSelector = form.dataset.authSelector || "authentic_request_login_confirm";
        const usernameId = form.dataset.usernameId || "login_userid";
        const passwordId = form.dataset.passwordId || "login_pwd";

        let authEl = document.getElementById(authSelector);
        if (!authEl) authEl = form.querySelector('input[name="' + authSelector + '"]');

        if (!authEl || !authEl.value) return true;

        const userEl = document.getElementById(usernameId) || form.querySelector('input[name="' + usernameId + '"]');
        const pwdEl = document.getElementById(passwordId) || form.querySelector('input[name="' + passwordId + '"]');
        if (!userEl || !pwdEl) return true;

        try {
            const key = await deriveKeyFromToken(authEl.value);
            const pwdEnc = await encryptField(key, pwdEl.value);
            pwdEl.value = pwdEnc.ct;

            ensureHidden(form, "encrypted", "1");
            ensureHidden(form, "enc_password_iv", pwdEnc.iv);
            ensureHidden(form, "enc_password_tag", pwdEnc.tag);

            return true;
        } catch (err) {
            console.error("encrypt-on-submit error:", err);
            return true;
        }
    }

    function init() {
        document.querySelectorAll('form[data-encrypt="true"]').forEach(form => {
            if (form.__encryptOnSubmitBound) return;
            form.__encryptOnSubmitBound = true;

            form.addEventListener("submit", evt => {
                if (!window.crypto || !window.crypto.subtle) return;
                evt.preventDefault();

                handleFormSubmit(form)
                    .then(() => form.submit())
                    .catch(() => form.submit());
            }, { passive: false });
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    window.encryptOnSubmitInit = init;
})();