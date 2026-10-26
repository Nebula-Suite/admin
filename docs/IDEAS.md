# Nebula — Ideas & Future Improvements

## Media Gallery
- **Zoom icon on image hover** — click to open a larger preview overlay/lightbox of the image without leaving the form
- **Drag & drop reorder** — fix native HTML5 drag to work smoothly with Alpine reactivity (consider SortableJS as lightweight alternative)
- **Bulk alt text** — apply same alt text to all images at once
- **Image crop/resize** — inline basic editing before upload

## Forms
- **Config-aware field component** — extract the "Use Config" checkbox + disabled input pattern into a reusable `nebulaConfigField` Alpine component
- **Store view switcher** — scope-aware fields that show "Use Default" checkbox and load per-store values
- **Unsaved changes warning** — detect dirty form state and warn before navigating away
- **Inline validation** — client-side validation from attribute rules before submit

## Grids
- **Column visibility toggle** — let users show/hide columns
- **Saved filters / bookmarks** — save filter presets
- **Inline editing** — edit cell values directly in the grid
- **Bulk actions** — select rows and apply actions

## General
- **Dark mode support** — Tailwind dark: variants for all components
- **Keyboard shortcuts** — Ctrl+S to save, Escape to go back
- **Toast notifications** — success/error messages after save
- **Undo** — undo last action (especially useful for image removal)
