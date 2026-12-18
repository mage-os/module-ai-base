import { execFileSync } from 'child_process';
import path from 'path';

/**
 * The Magento root when the suite runs from `vendor/mage-os/module-ai-base/tests/End-2-End` (or
 * the extension folder mounted at the same depth) and `E2E_MAGENTO_ROOT` is not set.
 */
const DEFAULT_MAGENTO_ROOT = path.resolve(__dirname, '../../../../../..');

/**
 * Runs a PHP snippet inside a bootstrapped Magento object manager, with `$om` already
 * available to it.
 *
 * Where that PHP runs is configurable, because the two places this suite runs reach Magento
 * differently. Locally the install is on the same filesystem, so `php` is enough. In CI the
 * store is a container the runner drives from outside, so the snippet has to be handed to it:
 * set `E2E_MAGENTO_EXEC` to the command that gets inside (`docker exec store`) and
 * `E2E_MAGENTO_ROOT` to the install's path in there. With neither set the snippet runs against
 * the local filesystem.
 *
 * The command is assembled as an argument list rather than a string, so nothing in the snippet
 * is ever interpreted by a shell on the way in.
 */
export function runMagentoPhp(body: string): string {
    const magentoRoot = process.env.E2E_MAGENTO_ROOT || DEFAULT_MAGENTO_ROOT;
    const script = `
        require '${magentoRoot}/app/bootstrap.php';
        $bootstrap = \\Magento\\Framework\\App\\Bootstrap::create('${magentoRoot}', $_SERVER);
        $om = $bootstrap->getObjectManager();
        ${body}
    `;

    const exec = (process.env.E2E_MAGENTO_EXEC || '').trim();
    if (exec === '') {
        return execFileSync('php', ['-r', script], { encoding: 'utf8' });
    }

    const [command, ...args] = exec.split(/\s+/);

    return execFileSync(command, [...args, 'php', '-r', script], { encoding: 'utf8' });
}
