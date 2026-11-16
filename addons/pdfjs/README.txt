PDF.js 4.10.38 (pdfjs-dist, https://github.com/mozilla/pdf.js), Apache License 2.0 (LICENSE).
Only the legacy (older-browser) minified ES module builds are kept, renamed from .mjs to .js (pdf.min.js,
pdf.worker.min.js): nginx and others serve .mjs as application/octet-stream, which browsers refuse to load as a module.
Used by the PDF learning object (appLms/modules/pdf/pdf.js). 4.2.67 and later fix CVE-2024-4367.
