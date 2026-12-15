<?php

declare(strict_types=1);

namespace Nebula\Form\Controller\Adminhtml\Form;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Form\Model\Validator;

class Validate extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly Validator $validator,
        private readonly LoggerInterface $logger,
        private readonly DefinitionAccessControl $definitionAccessControl
    ) {
        parent::__construct($context);
    }

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();

        try {
            /** @var \Magento\Framework\App\Request\Http $request */
            $request = $this->getRequest();
            $body = json_decode((string) $request->getContent(), true);
            $formId = $body['id'] ?? null;
            $formData = $body['data'] ?? [];

            $definition = $this->definitionResolver->resolve('form', $formId);
            $errors = $this->validator->validate($formData, $definition);

            if (empty($errors)) {
                return $result->setData(['valid' => true]);
            }

            return $result->setData(['valid' => false, 'errors' => $errors]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Form/Validate failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData(['valid' => false, 'message' => 'Validation request failed.']);
        }
    }

    /**
     * Magento backend ACL hook — see Save::_isAllowed for the underscore note.
     */
    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore
    protected function _isAllowed(): bool
    {
        try {
            /** @var \Magento\Framework\App\Request\Http $request */
            $request = $this->getRequest();
            $body = json_decode((string) $request->getContent(), true);
            $formId = $body['id'] ?? null;
            $definition = $this->definitionResolver->resolve('form', $formId);

            // Default-deny via the canonical DefinitionAccessControl: a definition
            // without an `acl` fails closed instead of falling back to "any
            // authenticated admin" (review F1).
            return $this->definitionAccessControl->isAllowed($definition);
        } catch (\Exception $e) {
            return false;
        }
    }
}
