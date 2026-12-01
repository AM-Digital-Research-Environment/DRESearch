<?php

declare(strict_types=1);

namespace DRESearch\Service;

use DRESearch\Search\TypesenseClientProvider;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Omeka\Settings\SettingsInterface;
use Psr\Container\ContainerInterface;

/**
 * Resolves the Typesense connection from three layers, most specific first:
 *   1. Omeka settings  (admin → Modules → DRE Search → Configure)
 *   2. Environment vars (TYPESENSE_HOST / TYPESENSE_API_KEY / …) — handy in
 *      Docker, where the same key is already in the compose .env
 *   3. module.config.php defaults (host "typesense", port 8108, …)
 *
 * Connection only — collection aliases live per-profile in dre_search.profiles.
 */
final class TypesenseClientProviderFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): TypesenseClientProvider
    {
        return self::create($container, $container->get('Config')['dre_search']['typesense'] ?? []);
    }

    /**
     * The provider for the given layer-3 defaults. uninstall() calls this
     * directly: Omeka merges an inactive module's configuration into Config
     * only from local.config.php, so a deactivated module would otherwise
     * resolve no host and skip revoking the keys it minted.
     *
     * @param array<string,mixed> $defaults
     */
    public static function create(ContainerInterface $container, array $defaults): TypesenseClientProvider
    {
        /** @var SettingsInterface $settings */
        $settings = $container->get('Omeka\Settings');

        $host = self::resolve($settings, 'dre_search_typesense_host', 'TYPESENSE_HOST', (string) ($defaults['host'] ?? ''));
        $port = (int) self::resolve($settings, 'dre_search_typesense_port', 'TYPESENSE_PORT', (string) ($defaults['port'] ?? 8108));
        $protocol = self::resolve($settings, 'dre_search_typesense_protocol', 'TYPESENSE_PROTOCOL', (string) ($defaults['protocol'] ?? 'http'));
        $apiKey = self::resolve($settings, 'dre_search_typesense_api_key', 'TYPESENSE_API_KEY', '');

        return new TypesenseClientProvider(
            $host,
            $port,
            $protocol,
            $apiKey,
            (float) ($defaults['search_timeout'] ?? 5.0),
            (float) ($defaults['index_timeout'] ?? 60.0),
            (float) ($defaults['connect_timeout'] ?? 2.0),
            // Looked up on the first public search only: the header bar and
            // other pages that never search do not build the profiles or mint.
            static fn(): ?\DRESearch\Search\TypesenseSearchKeyProvider => $container->has(\DRESearch\Search\TypesenseSearchKeyProvider::class)
                ? $container->get(\DRESearch\Search\TypesenseSearchKeyProvider::class)
                : null,
        );
    }

    /** Non-empty setting wins, then a non-empty env var, then the default. */
    private static function resolve(SettingsInterface $settings, string $settingKey, string $envKey, string $default): string
    {
        $value = (string) $settings->get($settingKey, '');
        if ($value !== '') {
            return $value;
        }
        $env = getenv($envKey);
        if ($env !== false && $env !== '') {
            return (string) $env;
        }
        return $default;
    }
}
