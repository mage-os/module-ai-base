<?php

declare(strict_types=1);

namespace MageOS\AiBase\Test\Unit\Stubs;

require_once __DIR__ . '/ModelGuidanceInterfaceFactoryStub.php';

use MageOS\AiBase\Api\Data\ModelGuidanceInterface;
use MageOS\AiBase\Api\Data\ModelGuidanceInterfaceFactory;
use MageOS\AiBase\Model\ModelGuidance;

/**
 * A ModelGuidanceInterfaceFactory that builds the real value object without an ObjectManager.
 *
 * Extends the factory (the generated one inside Magento, the stub elsewhere) and skips its
 * constructor, so it works in both places without mocking a generated class.
 */
final class FakeModelGuidanceFactory extends ModelGuidanceInterfaceFactory
{
    public function __construct()
    {
    }

    /**
     * @param array<string,mixed> $data
     */
    public function create(array $data = []): ModelGuidanceInterface
    {
        return new ModelGuidance(...$data);
    }
}
