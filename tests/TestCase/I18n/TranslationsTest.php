<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\I18n;

use Cake\I18n\I18n;
use Cake\I18n\Parser\PoFileParser;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * Checks the bundled translations against the extracted catalogue.
 */
class TranslationsTest extends TestCase
{
    protected const LOCALES = ['de_DE'];

    protected function tearDown(): void
    {
        I18n::setLocale('en_US');
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function localeProvider(): array
    {
        $locales = [];
        foreach (self::LOCALES as $locale) {
            $locales[$locale] = [$locale];
        }

        return $locales;
    }

    /**
     * Every string of the template is translated, and keeps its placeholders.
     */
    #[DataProvider('localeProvider')]
    public function testCatalogueIsComplete(string $locale): void
    {
        $dir = dirname(__DIR__, 3) . DS . 'resources' . DS . 'locales' . DS;
        $parser = new PoFileParser();
        $template = $parser->parse($dir . 'crowd.pot');
        $messages = $parser->parse($dir . $locale . DS . 'crowd.po');

        $this->assertNotEmpty($template);
        foreach ($template as $id => $entry) {
            $translated = $messages[$id]['_context'][''] ?? '';
            // Plural messages have one translation per form.
            $forms = is_array($translated) ? $translated : [$translated];
            $this->assertNotEmpty($forms, sprintf('"%s" is not translated to %s.', $id, $locale));
            foreach ($forms as $form) {
                $this->assertIsString($form);
                $this->assertNotSame('', $form, sprintf('"%s" is not translated to %s.', $id, $locale));
                $this->assertSame(
                    $this->placeholders((string)$id),
                    $this->placeholders($form),
                    sprintf('The placeholders of "%s" differ in %s.', $id, $locale),
                );
            }
        }
        $this->assertSame([], array_diff_key($messages, $template), 'Strings no longer in the template.');
    }

    public function testGermanIsUsed(): void
    {
        $this->assertSame('Sign in', __d('crowd', 'Sign in'));

        I18n::setLocale('de_DE');
        $this->assertSame('Anmelden', __d('crowd', 'Sign in'));
        $this->assertSame('Die Rolle Redaktion ist angelegt.', __d('crowd', 'The role {0} is created.', 'Redaktion'));
        $this->assertSame('Noch 1 Code übrig.', __dn('crowd', '{0} code left.', '{0} codes left.', 1, 1));
        $this->assertSame('Noch 3 Codes übrig.', __dn('crowd', '{0} code left.', '{0} codes left.', 3, 3));
    }

    /**
     * @return list<string>
     */
    protected function placeholders(string $text): array
    {
        preg_match_all('/\{\d+\}|\{\{\w+\}\}|_[A-Z]+_/', $text, $matches);
        $found = $matches[0];
        sort($found);

        return $found;
    }
}
