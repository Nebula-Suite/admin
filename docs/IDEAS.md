# Nebula: Ideas & Future Improvements

## Media Gallery
- **Zoom icon on image hover**. Click to open a larger preview overlay/lightbox of the image without leaving the form
- **Drag & drop reorder**. Fix native HTML5 drag to work smoothly with Alpine reactivity (consider SortableJS as lightweight alternative)
- **Bulk alt text**. Apply same alt text to all images at once
- **Image crop/resize**. Inline basic editing before upload

## Forms
- **Config-aware field component**. Extract the "Use Config" checkbox + disabled input pattern into a reusable `nebulaConfigField` Alpine component
- **Store view switcher**. Scope-aware fields that show "Use Default" checkbox and load per-store values
- **Unsaved changes warning**. Detect dirty form state and warn before navigating away
- **Inline validation**. Client-side validation from attribute rules before submit

## Grids
- **Column visibility toggle**, let users show/hide columns
- **Saved filters / bookmarks**, save filter presets
- **Inline editing**. Edit cell values directly in the grid
- **Bulk actions**. Select rows and apply actions

## General
- **Dark mode support**. Tailwind dark: variants for all components
- **Keyboard shortcuts**. Ctrl+S to save, Escape to go back
- **Toast notifications**, success/error messages after save
- **Undo**. Undo last action (especially useful for image removal)
