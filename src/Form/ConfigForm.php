<?php

declare(strict_types=1);

namespace DRESearch\Form;

use Laminas\Form\Element;
use Laminas\Form\Form;

/**
 * Module configuration form: the Typesense connection. Rendered inside Omeka's
 * own module-config <form> (which supplies the CSRF token), so this adds only
 * the fields. Leaving host or API key blank disables search — the module then
 * no-ops gracefully.
 */
class ConfigForm extends Form
{
    public function init(): void
    {
        $this->add([
            'name'    => 'dre_search_typesense_host',
            'type'    => Element\Text::class,
            'options' => [
                'label' => 'Typesense host', // @translate
                'info'  => 'Hostname reachable from PHP (e.g. "typesense" inside Docker). Leave blank to disable search.', // @translate
            ],
            'attributes' => ['placeholder' => 'typesense'],
        ]);

        $this->add([
            'name'       => 'dre_search_typesense_port',
            'type'       => Element\Text::class,
            'options'    => ['label' => 'Typesense port'], // @translate
            'attributes' => ['placeholder' => '8108'],
        ]);

        $this->add([
            'name'    => 'dre_search_typesense_protocol',
            'type'    => Element\Select::class,
            // The empty choice stores nothing, so TYPESENSE_PROTOCOL or the
            // default applies. Without it the select showed "http" for an
            // unset value, and saving any other field pinned http over an
            // https environment.
            'options' => [
                'label'         => 'Protocol', // @translate
                'empty_option'  => 'From the environment or default', // @translate
                'value_options' => ['http' => 'http', 'https' => 'https'],
            ],
        ]);

        $this->add([
            'name'    => 'dre_search_typesense_api_key',
            'type'    => Element\Password::class,
            'options' => [
                'label' => 'Typesense API key', // @translate
                'info'  => 'Used server-side only. Leave blank to keep the saved secret. A saved key takes precedence over the TYPESENSE_API_KEY environment variable; clear it to use the environment.', // @translate
            ],
            'attributes' => ['autocomplete' => 'new-password', 'placeholder' => '••••••••••••'],
        ]);

        $this->add([
            'name' => 'dre_search_clear_api_key',
            'type' => Element\Checkbox::class,
            'options' => [
                'label' => 'Clear the saved API key', // @translate
                'use_hidden_element' => true,
            ],
        ]);

        // Least privilege for public search: the API key above stays for
        // indexing and maintenance (Search\TypesenseSearchKeyProvider).
        $this->add([
            'name'    => 'dre_search_typesense_search_key',
            'type'    => Element\Password::class,
            'options' => [
                'label' => 'Typesense search-only key (optional)', // @translate
                'info'  => 'The key public searches use: create it in Typesense with only the documents:search action, on the module’s collection aliases. Leave blank to keep the saved key. With none saved and no TYPESENSE_SEARCH_API_KEY environment variable, the module creates one with the API key above.', // @translate
            ],
            'attributes' => ['autocomplete' => 'new-password', 'placeholder' => '••••••••••••'],
        ]);

        $this->add([
            'name' => 'dre_search_clear_search_key',
            'type' => Element\Checkbox::class,
            'options' => [
                'label' => 'Clear the saved search-only key', // @translate
                'use_hidden_element' => true,
            ],
        ]);

        // Everything optional — a blank host simply disables search. Collection
        // aliases are per-profile config (dre_search.profiles), not set here.
        $inputFilter = $this->getInputFilter();
        // A pasted host or port often carries a space, which would reach the
        // client as part of the URL; a port must be one a socket can use.
        $inputFilter->add([
            'name' => 'dre_search_typesense_host',
            'required' => false,
            'filters' => [['name' => \Laminas\Filter\StringTrim::class]],
        ]);
        $inputFilter->add([
            'name' => 'dre_search_typesense_port',
            'required' => false,
            'filters' => [['name' => \Laminas\Filter\StringTrim::class]],
            'validators' => [
                ['name' => \Laminas\Validator\Digits::class],
                ['name' => \Laminas\Validator\Between::class, 'options' => ['min' => 1, 'max' => 65535]],
            ],
        ]);
        foreach (
            [
            'dre_search_typesense_protocol',
            'dre_search_typesense_api_key',
            'dre_search_clear_api_key',
            'dre_search_typesense_search_key',
            'dre_search_clear_search_key',
            ] as $name
        ) {
            $inputFilter->add(['name' => $name, 'required' => false]);
        }
    }
}
