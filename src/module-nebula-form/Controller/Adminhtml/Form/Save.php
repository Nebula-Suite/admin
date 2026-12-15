<?php

declare(strict_types=1);

namespace Nebula\Form\Controller\Adminhtml\Form;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Form\Model\Form\AllowedFieldsCollector;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\Form\Model\Validator;

class Save extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly DefinitionResolverInterface $definitionResolver,
        private readonly SavePipeline $savePipeline,
        private readonly Validator $validator,
        private readonly AllowedFieldsCollector $allowedFieldsCollector,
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
            $entityId = $body['entityId'] ?? null;
            $formData = $body['data'] ?? [];

            $definition = $this->definitionResolver->resolve('form', $formId);

            $errors = $this->validator->validate($formData, $definition);

            if (!empty($errors)) {
                return $result->setData(['success' => false, 'errors' => $errors]);
            }

            // Whitelist filter: drop any request keys the form definition
            // doesn't declare. Without this addData() / setData() below would
            // accept arbitrary keys from a tampered request body.
            $allowed = array_flip($this->allowedFieldsCollector->collect($definition));
            $formData = is_array($formData) ? array_intersect_key($formData, $allowed) : [];

            // Persistence, the save-handler alias and both lifecycle events all live in the
            // pipeline, so every save path shares one sequence instead of each controller
            // growing its own.
            $saved = $this->savePipeline->save(
                (string) $formId,
                $definition,
                $formData,
                ['entityId' => $entityId, 'storeId' => $body['storeId'] ?? null]
            );

            $response = ['success' => true, 'entityId' => $saved['entityId']];
            if ($saved['messages'] !== []) {
                $response['messages'] = $saved['messages'];
            }
            if ($saved['redirectUrl'] !== null) {
                $response['redirectUrl'] = $saved['redirectUrl'];
            }

            return $result->setData($response);
        } catch (\Magento\Framework\Exception\LocalizedException $e) {
            return $result->setData(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('Nebula Form/Save failed: ' . $e->getMessage(), ['exception' => $e]);
            return $result->setData([
                'success' => false,
                'message' => 'Could not save the record. Check the admin error log.',
            ]);
        }
    }

    /**
     * Magento backend ACL hook. The leading underscore is required by the
     * \Magento\Backend\App\AbstractAction contract — phpcs PSR-12 flags it,
     * but renaming would break the framework override.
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
