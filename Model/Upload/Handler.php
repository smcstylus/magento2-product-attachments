<?php
/**
 * SMCstylus_ProductAttachments – Validated upload intake: validate, hash, place into storage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Upload;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use SMCstylus\ProductAttachments\Model\Storage;
use SMCstylus\ProductAttachments\Model\Token;

/**
 * Does NOT save the attachment row. The caller does Storage::put (done here) -> AttachmentRepository::save and,
 * if save throws, must call Storage::delete(token, ext) and rethrow. The caller also removes its own temp file.
 */
class Handler
{
    /** @var Validator */
    private Validator $validator;
    /** @var Storage */
    private Storage $storage;
    /** @var Token */
    private Token $token;

    public function __construct(Validator $validator, Storage $storage, Token $token)
    {
        $this->validator = $validator;
        $this->storage = $storage;
        $this->token = $token;
    }

    /**
     * @param array $file PHP $_FILES entry (tmp_name, name, size, error)
     * @return array{path:string,ext:string,mime:string,size:int,sha256:string,token:string}
     * @throws LocalizedException
     */
    public function store(array $file): array
    {
        $tmp = (string)($file['tmp_name'] ?? '');
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new LocalizedException(__('The file is larger than the server upload limit.'));
        }
        if ($err === UPLOAD_ERR_NO_FILE) {
            throw new LocalizedException(__('No file was selected.'));
        }
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) {
            throw new LocalizedException(__('The upload failed.'));
        }

        return $this->storePath($tmp, (string)($file['name'] ?? ''));
    }

    /**
     * Same validation for a trusted local file (import).
     *
     * @return array{path:string,ext:string,mime:string,size:int,sha256:string,token:string}
     * @throws LocalizedException
     */
    public function storePath(string $path, string $originalName): array
    {
        if (is_link($path) || realpath($path) === false) {
            throw new LocalizedException(__('The upload failed.'));
        }
        $errors = $this->validator->validate($path, $originalName);
        if ($errors) {
            throw new LocalizedException(new Phrase(implode(" ", $errors)));
        }
        $ext = $this->validator->extension($originalName);
        $token = $this->token->generate();
        $rel = $this->storage->put($path, $token, $ext);
        $stored = $this->storage->root() . '/' . $rel;

        return [
            'path' => $rel,
            'ext' => $ext,
            'mime' => Validator::CANONICAL_MIME[$ext],
            'size' => (int)filesize($stored),
            'sha256' => (string)hash_file('sha256', $stored),
            'token' => $token,
        ];
    }
}
