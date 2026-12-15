<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

interface CommentInterface
{
    public const COMMENT_ID = 'comment_id';
    public const STORE_ID = 'store_id';
    public const AUTHOR_ID = 'author_id';
    public const BODY = 'body';


    public function getCommentId(): ?int;

    public function setCommentId(int $commentId): self;

    public function getStoreId(): ?int;

    public function setStoreId(int $storeId): self;

    public function getAuthorId(): ?int;

    public function setAuthorId(?int $authorId): self;

    public function getBody(): ?string;

    public function setBody(?string $body): self;
}
