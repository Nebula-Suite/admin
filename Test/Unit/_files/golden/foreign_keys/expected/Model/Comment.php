<?php

declare(strict_types=1);

namespace Vendor\Module\Model;

use Magento\Framework\Model\AbstractModel;
use Vendor\Module\Api\Data\CommentInterface;
use Vendor\Module\Model\ResourceModel\Comment as CommentResource;

class Comment extends AbstractModel implements CommentInterface
{
    protected function _construct(): void
    {
        $this->_init(CommentResource::class);
    }

    public function getCommentId(): ?int
    {
        $value = $this->getData(self::COMMENT_ID);
        return $value === null ? null : (int) $value;
    }

    public function setCommentId(int $commentId): self
    {
        return $this->setData(self::COMMENT_ID, $commentId);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData(self::STORE_ID);
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(int $storeId): self
    {
        return $this->setData(self::STORE_ID, $storeId);
    }

    public function getAuthorId(): ?int
    {
        $value = $this->getData(self::AUTHOR_ID);
        return $value === null ? null : (int) $value;
    }

    public function setAuthorId(?int $authorId): self
    {
        return $this->setData(self::AUTHOR_ID, $authorId);
    }

    public function getBody(): ?string
    {
        $value = $this->getData(self::BODY);
        return $value === null ? null : (string) $value;
    }

    public function setBody(?string $body): self
    {
        return $this->setData(self::BODY, $body);
    }
}
