# Changelog

## [1.3.0] - 2026-10-15

- PDF support. `NebulaMedia.open({kind: 'file'})` lists and uploads PDFs instead of images, and the `kind` request parameter (`image`, `file`, `any`) selects the listing. Image pickers do not show PDFs.
- A `file` upload is refused unless its content is a PDF (`%PDF-` signature, detected and declared MIME) and it fits the size cap, `nebula_media/upload/pdf_max_size_mb`, default 10 MB.
- Optional Ghostscript sanitizing of `file` uploads (`nebula_media/upload/pdf_sanitize`, off by default). When on, the PDF is re-written through `gs` to drop JavaScript and embedded files. Without `gs` the file is kept as uploaded and a warning is logged. The flag and the binary path (`pdf_sanitize_binary`, empty to probe PATH, /opt/homebrew/bin, /usr/local/bin and /usr/bin) are system config fields under Nebula > Media Library. Each `gs` pass is killed after 60 seconds, and output above the PDF size limit is discarded; both keep the original and log a warning. The binary field runs any executable, and form fields and links are lost in the rewrite.

## [1.0.0] - Initial release

Initial release of `nebula/module-media`.

- Admin media gallery, file selection and image management tools.
- Composer installation for Magento Open Source and MageOS.
- PHP 8.3, 8.4 and 8.5 support.
- Nebula Community License (NCL) v1.0.
