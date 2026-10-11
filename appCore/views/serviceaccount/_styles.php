<style>
    /* Shared by the Service Account pages. Inline on purpose: style_override.css is cached under an unchanged ?v= URL. */
    .sa-page {
        --sa-green: var(--color-primary, #41652f);
        --sa-green-soft: color-mix(in srgb, var(--sa-green) 10%, #fff);
        --sa-line: #e6e9e4;
        --sa-muted: #6b7280;
        font-size: 14px;
    }

    .sa-page .sa-card {
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(16, 24, 40, .08);
        margin-bottom: 24px;
        overflow: hidden;
    }

    .sa-page .sa-card__head {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 18px 20px;
        flex-wrap: wrap;
    }

    .sa-page .sa-card__icon {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        border-radius: 50%;
        background: var(--sa-green-soft);
        color: var(--sa-green);
    }

    .sa-page .sa-card__icon svg {
        width: 24px;
        height: 24px;
    }

    .sa-page .sa-card__titles {
        flex: 1 1 260px;
        min-width: 0;
    }

    .sa-page .sa-card__titles h4 {
        margin: 0 0 2px;
        font-size: 20px;
        font-weight: 700;
        color: #111827;
    }

    .sa-page .sa-card__titles p {
        margin: 0;
        color: var(--sa-muted);
    }

    .sa-page .sa-card__body {
        padding: 0 20px 20px;
    }

    .sa-page .sa-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 40px;
        padding: 8px 16px;
        border-radius: 8px;
        border: 1px solid transparent;
        font-size: 14px;
        font-weight: 600;
        line-height: 1.2;
        cursor: pointer;
        transition: background-color .15s, border-color .15s, opacity .15s;
        white-space: nowrap;
        text-decoration: none;
    }

    .sa-page .sa-btn svg {
        width: 18px;
        height: 18px;
        flex: 0 0 auto;
    }

    .sa-page .sa-btn--primary {
        background: var(--sa-green);
        color: #fff;
    }

    .sa-page .sa-btn--primary:hover {
        opacity: .92;
    }

    .sa-page .sa-btn--primary:disabled {
        opacity: .6;
        cursor: not-allowed;
    }

    .sa-page .sa-btn--outline {
        background: #fff;
        color: var(--sa-green);
        border-color: color-mix(in srgb, var(--sa-green) 55%, #fff);
    }

    .sa-page .sa-btn--outline:hover {
        background: var(--sa-green-soft);
        border-color: var(--sa-green);
    }

    .sa-page .sa-btn--soft {
        background: var(--sa-green-soft);
        color: var(--sa-green);
    }

    .sa-page .sa-btn--soft:hover {
        background: color-mix(in srgb, var(--sa-green) 16%, #fff);
    }

    .sa-page .sa-btn--danger {
        background: #fff;
        color: #c0392b;
        border-color: #f0b8b0;
    }

    .sa-page .sa-btn--danger:hover {
        background: #fdf1ef;
        border-color: #c0392b;
    }

    .sa-page .sa-btn--ghost-danger {
        background: transparent;
        color: #c0392b;
    }

    .sa-page .sa-btn--ghost-danger:hover {
        background: #fdf1ef;
    }

    .sa-page .sa-btn--sm {
        min-height: 32px;
        padding: 4px 12px;
        font-size: 13px;
    }

    .sa-page .sa-btn:focus-visible, .sa-page .sa-icon-btn:focus-visible {
        outline: 2px solid var(--sa-green);
        outline-offset: 2px;
    }

    .sa-page .sa-alert {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 12px 16px;
        border-radius: 8px;
        margin: 0 0 16px;
    }

    .sa-page .sa-alert svg {
        width: 20px;
        height: 20px;
        flex: 0 0 auto;
        margin-top: 1px;
    }

    .sa-page .sa-alert--info {
        background: #e8f1fd;
        color: #1e4f91;
    }

    .sa-page .sa-alert--error {
        background: #fdecea;
        color: #912018;
    }

    .sa-page .sa-alert--success {
        background: #e7f4ea;
        color: #1d5b2a;
    }

    .sa-page .sa-alert ul {
        margin: 0;
        padding-left: 18px;
    }

    .sa-page .sa-alert__close {
        margin-left: auto;
        background: none;
        border: 0;
        color: inherit;
        cursor: pointer;
        padding: 0;
        line-height: 0;
    }

    .sa-page .sa-alert--warn {
        background: #fff7e6;
        border: 1px solid #f3d9a4;
        color: #7a4b00;
    }
</style>
