/**
 * nebulaField_image — image-upload Alpine component.
 *
 * On file selection the file is AJAX-uploaded to the field's Magento file-uploader
 * endpoint (config.uploadUrl, e.g. theme/design_config_fileUploader/save), which saves
 * it to a tmp media dir and returns { name, file, url }. Only that tmp descriptor is
 * serialized with the form, as `field[0][name|file|url]` — the value shape the design
 * config backend models (Magento\Theme\Model\Design\Backend\File) read on save. No binary
 * is posted with the form. When nothing new is uploaded the stored image is posted in the
 * stock `field[0][name|url]` shape: Magento's category Save blanks image attributes that
 * are missing from the post, so omitting the field would clear the stored value.
 */

import { createBaseField } from './base';
import type { NebulaFieldConfig, SerializedPair } from '../types';
import { t } from '../i18n';

interface UploadResult {
    name?: string;
    file?: string;
    url?: string;
    // Magento image-uploader endpoints (e.g. catalog/category_image/upload) return the
    // tmp upload path; the category image backend model needs it to move the file out of
    // the tmp dir on save. Design-config uploads omit it — then it is simply not serialized.
    tmp_name?: string;
    error?: string;
}

interface ImageFieldState {
    fieldName: string;
    disabled: boolean;
    uploadUrl: string;
    original: string;
    originalName: string;
    previewUrl: string;
    uploaded: UploadResult | null;
    uploading: boolean;
    removed: boolean;
    fileName: string;
    error: string | null;
    $el?: HTMLElement;
    handleUpload(event: Event): Promise<void>;
    clearImage(): void;
    removeImage(): void;
    serialize(): SerializedPair[];
    storedPairs(): SerializedPair[];
    currentAsset(): { url: string } | null;
}

export function registerImageField(): void {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('nebulaField_image', (config: NebulaFieldConfig = {}) => {
            const base = createBaseField(config);
            const original = typeof config.value === 'string' ? config.value : '';
            const originalName = typeof config.name === 'string' && config.name !== ''
                ? config.name
                : (original.split('?')[0] ?? '').split('/').pop() ?? '';
            const uploadUrl = typeof (config as { uploadUrl?: unknown }).uploadUrl === 'string'
                ? (config as { uploadUrl: string }).uploadUrl
                : '';

            return Object.assign(base, {
                uploadUrl,
                original,
                originalName,
                previewUrl: original,
                uploaded: null as UploadResult | null,
                uploading: false,
                removed: false,
                fileName: '',
                error: null as string | null,

                async handleUpload(this: ImageFieldState, event: Event): Promise<void> {
                    const input = event.target as HTMLInputElement;
                    const file = input.files && input.files[0];
                    input.value = '';
                    if (!file) {
                        return;
                    }

                    this.uploading = true;
                    this.error = null;
                    try {
                        const form = this.$el ? this.$el.closest('form') : null;
                        const formKey = form
                            ? form.querySelector<HTMLInputElement>('input[name="form_key"]')?.value ?? ''
                            : '';

                        const body = new FormData();
                        body.append(this.fieldName, file);
                        body.append('form_key', formKey);

                        const response = await fetch(this.uploadUrl, {
                            method: 'POST',
                            body,
                            credentials: 'same-origin',
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        const data = (await response.json()) as UploadResult;

                        if (!data || data.error || !data.file) {
                            this.error = (data && data.error) || t('Upload failed.');
                            return;
                        }

                        this.uploaded = {
                            name: data.name ?? '',
                            file: data.file,
                            url: data.url ?? '',
                            tmp_name: data.tmp_name ?? '',
                        };
                        this.previewUrl = data.url ?? this.previewUrl;
                        this.fileName = data.name ?? '';
                        this.removed = false;
                    } catch (e) {
                        this.error = e instanceof Error ? e.message : t('Upload failed.');
                    } finally {
                        this.uploading = false;
                    }
                },

                /** Cancel a pending new upload, reverting to the originally stored image. */
                clearImage(this: ImageFieldState): void {
                    this.uploaded = null;
                    this.previewUrl = this.original;
                    this.fileName = '';
                    this.removed = false;
                    this.error = null;
                },

                /** Remove the image entirely (deletes the stored value on save). */
                removeImage(this: ImageFieldState): void {
                    this.uploaded = null;
                    this.previewUrl = '';
                    this.fileName = '';
                    this.removed = true;
                    this.error = null;
                },

                serialize(this: ImageFieldState): SerializedPair[] {
                    if (!this.fieldName) {
                        return [];
                    }

                    // A disabled field cannot change, but still posts what is stored.
                    if (this.disabled) {
                        return this.storedPairs();
                    }

                    // A new upload: post the tmp descriptor (add or replace).
                    if (this.uploaded) {
                        const u = this.uploaded;
                        const pairs: SerializedPair[] = [
                            { name: this.fieldName + '[0][name]', value: u.name ?? '' },
                            { name: this.fieldName + '[0][file]', value: u.file ?? '' },
                            { name: this.fieldName + '[0][url]', value: u.url ?? '' },
                        ];
                        // Only emitted when the upload endpoint returned a tmp path (Magento
                        // image-uploader backed attributes such as the category image).
                        if (u.tmp_name) {
                            pairs.push({ name: this.fieldName + '[0][tmp_name]', value: u.tmp_name });
                        }
                        return pairs;
                    }

                    // Removed an existing image: post a delete marker so the backend clears it
                    // (an array without [0][name] makes Magento set the attribute to null).
                    if (this.removed && this.original) {
                        return [{ name: this.fieldName + '[0][delete]', value: '1' }];
                    }

                    return this.storedPairs();
                },

                /**
                 * The stored image, for the focal slots Pro fills. Null while an upload is pending,
                 * removed or locked, since a focal point belongs to a saved asset.
                 *
                 * @returns {{ url: string } | null}
                 */
                currentAsset(this: ImageFieldState): { url: string } | null {
                    if (this.disabled || this.uploaded || this.removed || !this.original) {
                        return null;
                    }

                    return { url: this.original };
                },

                storedPairs(this: ImageFieldState): SerializedPair[] {
                    if (!this.original || !this.originalName) {
                        return [];
                    }

                    return [
                        { name: this.fieldName + '[0][name]', value: this.originalName },
                        { name: this.fieldName + '[0][url]', value: this.original },
                    ];
                },
            });
        });
    });
}
