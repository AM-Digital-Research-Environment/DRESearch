<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Settings\BlockProfiles;
use DRESearch\Settings\ProfileRegistry;
use DRESearch\Settings\SiteSelection;
use DRESearch\Site\BlockLayout\SearchBlockSettings;
use DRESearch\View\ClientStrings;
use DRESearch\View\SurfaceBootstrap;
use Laminas\I18n\Translator\Translator;
use PHPUnit\Framework\TestCase;

/**
 * language/fr.mo as Omeka loads it: merged into core's own French, in one text
 * domain. `npm run lint:i18n` judges the file by itself; this is the file at
 * work, with the loader and the core catalogue a French site has.
 */
final class FrenchCatalogueTest extends TestCase
{
    /**
     * Strings whose French departs from core's, all agreed in DRE-theme's
     * docs/GLOSSARY-FR.md: "Search" labels a button, core's "Editeur" for a
     * publisher lacks its accent, and an editor is a "Responsable d’édition",
     * because core's "Éditeur" is the same word as the publisher.
     */
    private const DEPARTURES = ['Editor', 'Publisher', 'Search'];

    private static function core(): string
    {
        $vendor = getenv('OMEKA_VENDOR') ?: '/var/www/html/vendor/autoload.php';
        return dirname($vendor, 2) . '/application/language/fr.mo';
    }

    private function translator(bool $withModule = true): Translator
    {
        if (!class_exists(\Omeka\I18n\GettextLoader::class) && !class_exists(Translator::class)) {
            self::markTestSkipped('Requires Omeka core.');
        }
        if (!is_readable(self::core())) {
            self::markTestSkipped('Requires Omeka core\'s language files.');
        }
        $translator = new Translator();
        $translator->addTranslationFile('gettext', self::core(), 'default', 'fr');
        if ($withModule) {
            $translator->addTranslationFile('gettext', dirname(__DIR__, 2) . '/language/fr.mo', 'default', 'fr');
        }
        $translator->setLocale('fr');
        return $translator;
    }

    /** Laminas throws on catalogues with different numbers of plural forms: every French page would fail. */
    public function testItMergesIntoCoresCatalogue(): void
    {
        $translator = $this->translator();
        self::assertSame('Documents de recherche', $translator->translate('Research items'));
        self::assertSame('résultats', $translator->translate('results'));
        self::assertSame("Type\u{a0}:", sprintf($translator->translate('%s:'), 'Type'));
        self::assertSame('Contenus', $translator->translate('Items'), 'Core\'s own strings are still there.');
    }

    public function testItKeepsCoresFrench(): void
    {
        $core = $this->translator(false);
        $merged = $this->translator();
        $plain = static fn(string $s): string => strtr($s, ["\u{a0}" => ' ', "\u{202f}" => ' ', '’' => "'"]);
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/language/template.pot');
        preg_match_all('/^msgid "(.+)"$/m', $template, $matches);
        $different = [];
        foreach (array_map('stripcslashes', $matches[1]) as $msgid) {
            $cores = $core->translate($msgid);
            if ($cores !== $msgid && $plain($cores) !== $plain($merged->translate($msgid))) {
                $different[] = $msgid;
            }
        }
        sort($different);
        self::assertSame(self::DEPARTURES, $different);
    }

    /**
     * Whatever the pages translate at run time has a translation: a label the
     * extractor does not see (a sort's, say) shows English on a French page.
     */
    public function testEveryLabelOfEveryCorpusIsInTheCatalogue(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__, 2) . '/language/template.pot');
        $missing = [];
        $translate = static function (string $s) use ($template, &$missing): string {
            if (!str_contains($template, "\nmsgid \"" . addcslashes($s, "\\\"\n\t") . "\"\n")) {
                $missing[$s] = true;
            }
            return $s;
        };
        $surface = new SurfaceBootstrap(
            $translate,
            static fn(string $path): string => $path,
            static fn(string $route): string => $route,
        );
        $config = (require dirname(__DIR__, 2) . '/config/module.config.php')['dre_search'];
        $registry = ProfileRegistry::fromArray($config['profiles'], [new SiteSelection(4, 'wm2w', [], true)], $config['site_corpus']);
        foreach ($registry->all() as $profile) {
            $surface->federatedTab($profile, $surface->corpus($profile, new SearchBlockSettings([], $profile)));
            $translate($profile->dateLabel());
        }
        foreach (BlockProfiles::names() as $layout) {
            $translate((string) BlockProfiles::labelFor($layout));
        }
        foreach (ClientStrings::table() as $english) {
            $translate($english);
        }
        self::assertSame([], array_keys($missing));
    }
}
