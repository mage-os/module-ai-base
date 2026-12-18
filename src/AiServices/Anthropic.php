<?php

declare(strict_types=1);

namespace MageOS\AiBase\AiServices;

use MageOS\AiBase\Api\Data\FieldDescriptorInterfaceFactory;
use MageOS\AiBase\Api\Data\ModelGuidanceInterface;
use MageOS\AiBase\Api\Data\ModelGuidanceInterfaceFactory;
use MageOS\AiBase\Api\Data\ModelTier;
use MageOS\AiBase\Api\JsonFetcherInterface;
use MageOS\AiBase\Api\ModelGuideProviderInterface;
use MageOS\AiBase\Api\ModelListProviderInterface;

class Anthropic extends AbstractAiService implements ModelListProviderInterface, ModelGuideProviderInterface
{
    use ModelListTrait;

    /**
     * Anthropic model listing endpoint.
     */
    private const MODELS_URL = 'https://api.anthropic.com/v1/models';

    /**
     * API version header value required by the Anthropic API.
     */
    private const API_VERSION = '2023-06-01';

    /**
     * Tier per model family, for models of {@see GUIDED_GENERATION} or later.
     *
     * Keyed on the family rather than on full ids, so a model that only arrives through Refresh
     * Models (`claude-haiku-6`, a dated snapshot) gets the same label as the curated one.
     */
    private const FAMILY_TIERS = [
        'haiku'  => ModelTier::Fast,
        'sonnet' => ModelTier::Balanced,
        'opus'   => ModelTier::MostCapable,
        'fable'  => ModelTier::MostCapable,
    ];

    /**
     * The first Claude generation the tiers describe.
     *
     * A family keeps its name across generations but not its place: Opus 4.7 or Claude 3 Opus is
     * not what "Most capable" means today. Those get no tier, so the form shows them unlabelled
     * instead of lighting a card that would point at a different model.
     */
    private const GUIDED_GENERATION = 5;

    /**
     * A current-style model id: `claude-<family>-<generation>`, then an optional minor version or
     * snapshot date. Ids from before generation 4 put the generation first (`claude-3-opus-...`)
     * and do not match. The generation is capped at two digits so a dated id without a version
     * cannot pass its date off as one.
     */
    private const MODEL_ID_PATTERN = '/^claude-([a-z]+)-(\d{1,2})(?:-|$)/';

    /**
     * The model suggested to an administrator without a preference: the current Sonnet, which
     * Anthropic positions as speed and capability for everyday work.
     */
    private const RECOMMENDED_MODEL = 'claude-sonnet-5-5';

    /**
     * The current Haiku, behind the Fast card.
     */
    private const FAST_MODEL = 'claude-haiku-5-5';

    /**
     * The current Opus, behind the Most capable card. Fable 5.1 is stronger still but runs much
     * longer turns, so it stays a deliberate pick from the full list rather than the default for
     * "Most capable".
     */
    private const MOST_CAPABLE_MODEL = 'claude-opus-5-5';

    /**
     * The model behind each tier card, keyed on the tier's value.
     *
     * A lookup rather than a `match`, so a tier added to {@see ModelTier} in a minor release gets
     * null (no card) instead of an `UnhandledMatchError`. Protected, so a subclass can put another
     * model behind a card (Fable 5.1 behind Most capable, say) by overriding it.
     *
     * @var array<string, string>
     */
    protected const TIER_MODELS = [
        ModelTier::Fast->value => self::FAST_MODEL,
        ModelTier::Balanced->value => self::RECOMMENDED_MODEL,
        ModelTier::MostCapable->value => self::MOST_CAPABLE_MODEL,
    ];

    /**
     * @param FieldDescriptorInterfaceFactory $fieldFactory
     * @param JsonFetcherInterface $modelListFetcher
     * @param ModelGuidanceInterfaceFactory $modelGuidanceFactory
     */
    public function __construct(
        FieldDescriptorInterfaceFactory $fieldFactory,
        private readonly JsonFetcherInterface $modelListFetcher,
        private readonly ModelGuidanceInterfaceFactory $modelGuidanceFactory,
    ) {
        parent::__construct($fieldFactory);
    }

    /**
     * @inheritdoc
     */
    public function getCode(): string
    {
        return 'anthropic';
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return 'Anthropic';
    }

    /**
     * @inheritdoc
     */
    public function getSupportedModels(): array
    {
        return [
            'claude-fable-5-1'          => 'Claude Fable 5.1',
            'claude-opus-5-5'           => 'Claude Opus 5.5',
            'claude-sonnet-5-5'         => 'Claude Sonnet 5.5',
            'claude-haiku-5-5'          => 'Claude Haiku 5.5',
            'claude-opus-5'             => 'Claude Opus 5',
            'claude-sonnet-5'           => 'Claude Sonnet 5',
            'claude-opus-4-7'           => 'Claude Opus 4.7',
            'claude-sonnet-4-6'         => 'Claude Sonnet 4.6',
            'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5',
        ];
    }

    /**
     * @inheritdoc
     */
    public function getConfigurationFields(): array
    {
        return [
            $this->apiKeyField(),
            $this->modelField($this->getSupportedModels()),
        ];
    }

    /**
     * @inheritdoc
     */
    public function fetchModels(#[\SensitiveParameter] array $configuration): array
    {
        $response = $this->modelListFetcher->getJson(self::MODELS_URL, [
            'x-api-key' => $this->resolveApiKey($configuration),
            'anthropic-version' => self::API_VERSION,
        ]);

        return $this->parseDataModelList($response, 'display_name');
    }

    /**
     * @inheritdoc
     */
    public function getModelGuidance(string $model): ?ModelGuidanceInterface
    {
        $tier = $this->getModelTier($model);

        return $tier === null ? null : $this->modelGuidanceFactory->create([
            'tier' => $tier,
            'isRecommended' => $model === self::RECOMMENDED_MODEL,
        ]);
    }

    /**
     * @inheritdoc
     */
    public function getTierModel(ModelTier $tier): ?string
    {
        return static::TIER_MODELS[$tier->value] ?? null;
    }

    /**
     * The tier of a known family from the guided generation on, or null for anything else.
     *
     * @param string $model
     * @return ModelTier|null
     */
    private function getModelTier(string $model): ?ModelTier
    {
        if (preg_match(self::MODEL_ID_PATTERN, $model, $parts) !== 1) {
            return null;
        }

        return (int) $parts[2] >= self::GUIDED_GENERATION ? (self::FAMILY_TIERS[$parts[1]] ?? null) : null;
    }
}
