/**
 * The email kit — the free package's published cross-package JS contract.
 *
 * Nebula Pro's block builder and Header & Footer screens need the same template
 * parsing, CSS scoping and token model the free source editor uses. Before the
 * 2026-08-24 split they simply imported them, because both halves compiled out of
 * this one theme. They are separate packages now, and a Pro bundle reaching into
 * `js/dist/` for free source is the boundary problem D37 fixed for the dashboard
 * and 2026-08-12 fixed for the image editor.
 *
 * So the free package PUBLISHES them on `window.NebulaEmailKit` and Pro consumes
 * that global, exactly as `module-nebula-cms` consumes `window.NebulaImageEditor`.
 * Nothing is duplicated and nothing is imported across the boundary.
 *
 * This is a published contract: the global's name and the shape below are depended
 * on by qoliber/module-nebula-email-block-builder. Add to it freely; do not rename
 * or remove without changing that package in the same wave.
 *
 * `makeCodeEditor` is deliberately NOT here. It pulls CodeMirror, which was 550kb of the
 * 573kb this bundle weighed when the two shipped together — and the block builder, the
 * page that loads this on every visit, has no code editor at all. It is published
 * separately as `window.NebulaEmailCodeEditor` by code-editor-kit.ts, and only the
 * Header & Footer screen loads it.
 */
import { splitTemplateContent, joinTemplateContent, HEADER_INCLUDE, FOOTER_INCLUDE } from './templateContent';
import { isCssPayload } from './emailCssPayload';
import { scopeCss } from './scopeCss';
import {
    parseEmailBody, tokenizeEmailBody, serializeEmailBody,
    escapeAttr, renderTransInner, transText, EMAIL_TOKEN_CLASS,
} from '../fields/emailTokenModel';

const kit = {
    splitTemplateContent, joinTemplateContent, HEADER_INCLUDE, FOOTER_INCLUDE,
    isCssPayload,
    scopeCss,
    parseEmailBody, tokenizeEmailBody, serializeEmailBody,
    escapeAttr, renderTransInner, transText, EMAIL_TOKEN_CLASS,
} as const;

declare global {
    interface Window { NebulaEmailKit?: typeof kit }
}

window.NebulaEmailKit = kit;

export type NebulaEmailKit = typeof kit;
