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
        return crypto.subtle.importKey("raw", digest, {name: "AES-GCM"}, false, ["encrypt"]);
    }

    async function encryptField(key, plaintext) {
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const encoded = new TextEncoder().encode(plaintext);
        const encryptedBuf = await crypto.subtle.encrypt({name: "AES-GCM", iv}, key, encoded);
        const encryptedBytes = new Uint8Array(encryptedBuf);

        const combined = new Uint8Array(iv.byteLength + encryptedBytes.byteLength);
        combined.set(iv, 0);
        combined.set(encryptedBytes, iv.byteLength);
        const encryptedBase64 = abToBase64(combined);

        return {
            combined: encryptedBase64
        };
    }

    // crypto.subtle only exists on HTTPS pages. On plain HTTP, sjcl produces the same AES-256-GCM payload.
    function sjclEncrypt(token, plaintext) {
        const ivHex = Array.from(crypto.getRandomValues(new Uint8Array(12)), b => b.toString(16).padStart(2, "0")).join("");
        const ivBits = sjcl.codec.hex.toBits(ivHex);
        const key = new sjcl.cipher.aes(sjcl.hash.sha256.hash(sjcl.codec.utf8String.toBits(token)));
        const ct = sjcl.mode.gcm.encrypt(key, sjcl.codec.utf8String.toBits(plaintext), ivBits, [], 128);
        return {combined: sjcl.codec.base64.fromBits(sjcl.bitArray.concat(ivBits, ct))};
    }

    function ensureHidden(form, name, value) {
        // only an earlier hidden copy: the submit button shares this name, and
        // removing it made the Sign in button vanish on every submit
        const prev = form.querySelector('input[type="hidden"][name="' + name + '"]');
        if (prev) prev.remove();
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.appendChild(input);
        return input;
    }

    async function handleFormSubmit(form) {
        if (!window.crypto || !window.crypto.getRandomValues || (!window.crypto.subtle && !window.sjcl)) {
            return false;
        }

        const authSelector = form.dataset.authSelector || "authentic_request_login_confirm";
        const usernameId = form.dataset.usernameId || "login_userid";
        const passwordIds = (form.dataset.passwordIds || form.dataset.passwordId || "login_pwd").split(",").map(id => id.trim());

        let authEl = document.getElementById(authSelector);
        if (!authEl) authEl = form.querySelector('input[name="' + authSelector + '"]');
        if (!authEl || !authEl.value) return true;

        // login forms carry a username field; forms with several password fields (password change) do not
        const userEl = document.getElementById(usernameId) || form.querySelector('input[name="' + usernameId + '"]');
        const pwdEls = passwordIds
            .map(id => document.getElementById(id) || form.querySelector('input[name="' + id + '"]'))
            .filter(Boolean);
        if (!pwdEls.length || (!userEl && !form.dataset.passwordIds)) return true;

        try {
            const key = window.crypto.subtle ? await deriveKeyFromToken(authEl.value) : null;
            for (const pwdEl of pwdEls) {
                const pwdEnc = key
                    ? await encryptField(key, pwdEl.value)
                    : sjclEncrypt(authEl.value, pwdEl.value);
                pwdEl.value = pwdEnc.combined;
            }
            ensureHidden(form, "encrypted", "1");

            return true;
        } catch (err) {
            console.error("encrypt-on-submit error:", err);
            return false;
        }
    }

    const INSECURE_MSG = "Secure sign-in is unavailable in this browser.";

    function init() {
        document.querySelectorAll('form[data-encrypt="true"]').forEach(form => {
            if (form.__encryptOnSubmitBound) return;
            form.__encryptOnSubmitBound = true;

            form.addEventListener("submit", evt => {
                evt.preventDefault();
                // form.submit() drops the clicked button, which handlers check by name
                if (evt.submitter && evt.submitter.name) ensureHidden(form, evt.submitter.name, evt.submitter.value);
                // never fall back to sending the password in cleartext
                const fail = () => {
                    alert(INSECURE_MSG);
                    // a page script may have disabled the button while signing in
                    form.querySelectorAll('[type="submit"]:disabled').forEach(btn => { btn.disabled = false; });
                };
                handleFormSubmit(form)
                    .then(ok => ok ? form.submit() : fail())
                    .catch(fail);
            }, {passive: false});
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    window.encryptOnSubmitInit = init;
})();