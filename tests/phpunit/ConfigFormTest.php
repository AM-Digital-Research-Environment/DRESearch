<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Form\ConfigForm;
use Laminas\Form\Element\Select;
use PHPUnit\Framework\TestCase;

/** The module's Typesense connection form. */
final class ConfigFormTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(\Laminas\Form\Form::class)) {
            self::markTestSkipped('Requires Omeka core.');
        }
    }

    /**
     * A saved protocol beats TYPESENSE_PROTOCOL. With no empty choice the
     * select showed "http" for an unset value, and saving the form for any
     * other field pinned http over an https environment.
     */
    public function testAnUnsetProtocolStaysUnsetWhenTheFormIsSaved(): void
    {
        $form = new ConfigForm();
        $form->init();
        $protocol = $form->get('dre_search_typesense_protocol');
        self::assertInstanceOf(Select::class, $protocol);
        self::assertNotNull($protocol->getEmptyOption());

        $form->setData(['dre_search_typesense_host' => 'typesense', 'dre_search_typesense_protocol' => '']);

        self::assertTrue($form->isValid());
        self::assertSame('', (string) ($form->getData()['dre_search_typesense_protocol'] ?? ''));
    }

    public function testThePortMustBeAUsableNumberAndHostAndPortAreTrimmed(): void
    {
        foreach (['abc' => false, '0' => false, '70000' => false, ' 8108 ' => true, '' => true] as $port => $valid) {
            $form = new ConfigForm();
            $form->init();
            $form->setData(['dre_search_typesense_host' => ' typesense ', 'dre_search_typesense_port' => (string) $port]);
            self::assertSame($valid, $form->isValid(), "port '{$port}'");
            if ($valid) {
                self::assertSame('typesense', $form->getData()['dre_search_typesense_host']);
                self::assertSame(trim((string) $port), $form->getData()['dre_search_typesense_port']);
            }
        }
    }
}
