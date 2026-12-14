<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use FWK\Core\Theme\Dtos\FormFieldsContact;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting;

/**
 * This is the 'ContactFormFields' class.
 * It reads the fields a contact form widget (contactForm) posts: its contactFormField pieces, at any depth of the form
 * (a row is a group), as [datum => required]. A datum is the piece's fieldKey, the name LogiCommerce's contact form takes
 * (the name when none is saved, as the store paints it); a datum the merchant repeats is required when either piece
 * requires it, and brings the message in: the form sends the other values of a repeated datum inside the message, so
 * nothing the shopper types is dropped. What the store does not paint is not read: a
 * hidden piece, one the visitor is not shown, and what they hold. MagicfrontTc::getRouteTc() turns them into the contact
 * form's Tc.
 *
 * @see ContactFormFields::getFields()
 * @see MagicfrontTc::getRouteTc()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
abstract class ContactFormFields {

    private const ON = [true, 'true', 1, '1'];

    /** The fieldKey property's default: what the store paints and posts when no datum is saved. */
    private const DEFAULT_KEY = FormFieldsContact::FIRST_NAME;

    /**
     * Returns the fields of the given contact form, with whether it requires each one
     *
     * @param PluginPage $form
     *
     * @return array
     */
    public static function getFields(PluginPage $form): array {
        $fields = [];
        $stack = $form->getSubpages() ?? [];
        while ($stack !== []) {
            $widget = array_shift($stack);
            if (!$widget instanceof PluginPage) {
                continue;
            }
            $settings = $widget->getModuleSettings();
            if (WidgetLocator::isHidden($settings) || !WidgetLocator::isShownToVisitor($settings)) {
                continue;
            }
            if ((string) $widget->getCustomType() === WidgetFamily::CONTACT_FORM_FIELD) {
                $fields = self::withField($fields, $settings);
            }
            $stack = array_merge($stack, $widget->getSubpages() ?? []);
        }
        return $fields;
    }

    /**
     * Returns the given fields with the datum of the field piece with the given settings, when it is a contact datum
     *
     * @param array $fields
     * @param array $settings
     *
     * @return array
     */
    private static function withField(array $fields, array $settings): array {
        $key = $settings[WidgetSetting::FIELD_KEY] ?? self::DEFAULT_KEY;
        if (!is_string($key) || !in_array($key, MagicfrontTc::CONTACT_FIELDS, true)) {
            return $fields;
        }
        if (array_key_exists($key, $fields)) {
            $fields[FormFieldsContact::COMMENT] = $fields[FormFieldsContact::COMMENT] ?? false;
        }
        $fields[$key] = ($fields[$key] ?? false) || in_array($settings[WidgetSetting::REQUIRED] ?? false, self::ON, true);
        return $fields;
    }
}
