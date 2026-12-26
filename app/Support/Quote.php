<?php

namespace App\Support;

use App\Models\Setting;

/** Choices offered by the homepage quote builder. A blank price means "priced in your quote", never zero. */
class Quote
{
    public static function config(): array
    {
        $saved = json_decode((string) Setting::get('quote_builder', ''), true);

        return array_replace(self::defaults(), is_array($saved) ? $saved : []);
    }

    public static function defaults(): array
    {
        return [
            'enabled'  => true,
            'currency' => 'USD',
            'intro'    => 'No price lists to decode. Pick what you need and see an itemised quote, line by line.',
            'types'    => [
                ['name' => 'Business website', 'price' => null],
                ['name' => 'Online store', 'price' => null],
                ['name' => 'Landing page', 'price' => null],
                ['name' => 'Mobile app', 'price' => null],
            ],
            'levels'   => [
                ['name' => 'Standard', 'price' => null],
                ['name' => 'Premium', 'price' => null],
            ],
            'page_price' => null,
            'pages'      => 5,
            'options'    => [
                ['name' => 'Online booking', 'price' => null, 'on' => true],
                ['name' => 'WhatsApp chat', 'price' => null, 'on' => true],
                ['name' => 'Online payments', 'price' => null, 'on' => false],
                ['name' => 'Multiple languages', 'price' => null, 'on' => false],
                ['name' => 'SEO setup', 'price' => null, 'on' => false],
                ['name' => 'Hosting & domain', 'price' => null, 'on' => true],
            ],
        ];
    }
}
