import { runMagentoPhp } from './runMagentoPhp';

/**
 * Stores a model list the way versions before per-row lists did: once per provider code, at
 * `mageos_ai/services/models/<code>`. An install that refreshed before upgrading still has one, and
 * it is what a newly added row of that provider is offered.
 *
 * Nothing in the admin writes this path any more, so the only way to get one is to put it there.
 * `seed()` and `remove()` are meant to be paired in a try/finally, so a failing assertion does not
 * leave the list behind for the next spec.
 */
export class LegacyModelListFixture {
    constructor(private readonly serviceCode: string) {}

    /**
     * The payload travels base64-encoded, so no model id or label is ever read as PHP.
     */
    seed(models: Record<string, string>): void {
        const payload = Buffer.from(JSON.stringify({ models })).toString('base64');
        runMagentoPhp(`
            $om->get(\\Magento\\Framework\\App\\Config\\Storage\\WriterInterface::class)
                ->save(${this.configPathLiteral()}, base64_decode('${payload}'));
            $om->get(\\Magento\\Framework\\App\\Cache\\TypeListInterface::class)->cleanType('config');
        `);
    }

    remove(): void {
        runMagentoPhp(`
            $om->get(\\Magento\\Framework\\App\\Config\\Storage\\WriterInterface::class)
                ->delete(${this.configPathLiteral()});
            $om->get(\\Magento\\Framework\\App\\Cache\\TypeListInterface::class)->cleanType('config');
        `);
    }

    /**
     * The config path as a PHP string literal. JSON's double-quoted string is valid PHP only for
     * text without `$` or backslashes, which a provider code never has.
     */
    private configPathLiteral(): string {
        return JSON.stringify(`mageos_ai/services/models/${this.serviceCode}`);
    }
}
