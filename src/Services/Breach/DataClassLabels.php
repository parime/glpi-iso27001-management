<?php

/**
 * -------------------------------------------------------------------------
 * GLPI GRC Manager plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/glpi-grc-manager
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Grcmanager\Services\Breach;

/**
 * Issue #1960 : types de données exposées, dans la langue courante (celle du destinataire pendant la
 * composition d'une notification). Les fournisseurs donnent des noms anglais, communs à Have I Been
 * Pwned (https://haveibeenpwned.com/api/v3/dataclasses) et à XposedOrNot (champ exposedData) ; un type
 * absent de cette liste est affiché tel que reçu.
 */
final class DataClassLabels
{
    /**
     * @param list<string> $classes
     * @return list<string>
     */
    public static function translate(array $classes): array
    {
        $labels = array_change_key_case(self::labels());

        return array_map(static fn (string $class): string => $labels[strtolower(trim($class))] ?? $class, $classes);
    }

    /**
     * @return array<string, string> nom du fournisseur => libellé
     */
    private static function labels(): array
    {
        return [
            'Account balances'               => __('Account balances', 'grcmanager'),
            'Address book contacts'          => __('Address book contacts', 'grcmanager'),
            'Ages'                           => __('Ages', 'grcmanager'),
            'Audio recordings'               => __('Audio recordings', 'grcmanager'),
            'Auth tokens'                    => __('Auth tokens', 'grcmanager'),
            'Avatars'                        => __('Avatars', 'grcmanager'),
            'Bank account numbers'           => __('Bank account numbers', 'grcmanager'),
            'Biometric data'                 => __('Biometric data', 'grcmanager'),
            'Browser user agent details'     => __('Browser user agent details', 'grcmanager'),
            'Browsing histories'             => __('Browsing histories', 'grcmanager'),
            'Chat logs'                      => __('Chat logs', 'grcmanager'),
            'Citizenship statuses'           => __('Citizenship statuses', 'grcmanager'),
            'Credit cards'                   => __('Credit cards', 'grcmanager'),
            'Credit card CVV'                => __('Credit card CVV', 'grcmanager'),
            'Partial credit card data'       => __('Partial credit card data', 'grcmanager'),
            'Dates of birth'                 => __('Dates of birth', 'grcmanager'),
            'Partial dates of birth'         => __('Partial dates of birth', 'grcmanager'),
            'Years of birth'                 => __('Years of birth', 'grcmanager'),
            'Places of birth'                => __('Places of birth', 'grcmanager'),
            'Device information'             => __('Device information', 'grcmanager'),
            'Driver\'s licenses'             => __('Driver\'s licenses', 'grcmanager'),
            'Education levels'               => __('Education levels', 'grcmanager'),
            'Email addresses'                => __('Email addresses', 'grcmanager'),
            'Recovery email addresses'       => __('Recovery email addresses', 'grcmanager'),
            'Email messages'                 => __('Email messages', 'grcmanager'),
            'Employers'                      => __('Employers', 'grcmanager'),
            'Encrypted keys'                 => __('Encrypted keys', 'grcmanager'),
            'Ethnicities'                    => __('Ethnicities', 'grcmanager'),
            'Family members\' names'         => __('Family members\' names', 'grcmanager'),
            'Financial transactions'         => __('Financial transactions', 'grcmanager'),
            'Genders'                        => __('Genders', 'grcmanager'),
            'Geographic locations'           => __('Geographic locations', 'grcmanager'),
            'Government issued IDs'          => __('Government issued IDs', 'grcmanager'),
            'Health insurance information'   => __('Health insurance information', 'grcmanager'),
            'Historical passwords'           => __('Historical passwords', 'grcmanager'),
            'Income levels'                  => __('Income levels', 'grcmanager'),
            'IP addresses'                   => __('IP addresses', 'grcmanager'),
            'Job applications'               => __('Job applications', 'grcmanager'),
            'Job titles'                     => __('Job titles', 'grcmanager'),
            'Login histories'                => __('Login histories', 'grcmanager'),
            'MAC addresses'                  => __('MAC addresses', 'grcmanager'),
            'Marital statuses'               => __('Marital statuses', 'grcmanager'),
            'Names'                          => _x('exposed data', 'Names', 'grcmanager'),
            'Nationalities'                  => __('Nationalities', 'grcmanager'),
            'Nicknames'                      => __('Nicknames', 'grcmanager'),
            'Occupations'                    => __('Occupations', 'grcmanager'),
            'Passport numbers'               => __('Passport numbers', 'grcmanager'),
            'Password hints'                 => __('Password hints', 'grcmanager'),
            'Password strengths'             => __('Password strengths', 'grcmanager'),
            'Passwords'                      => __('Passwords', 'grcmanager'),
            'Payment histories'              => __('Payment histories', 'grcmanager'),
            'Payment methods'                => __('Payment methods', 'grcmanager'),
            'Personal health data'           => __('Personal health data', 'grcmanager'),
            'Personal interests'             => __('Personal interests', 'grcmanager'),
            'Phone numbers'                  => __('Phone numbers', 'grcmanager'),
            'Physical addresses'             => __('Physical addresses', 'grcmanager'),
            'Political views'                => __('Political views', 'grcmanager'),
            'Private messages'               => __('Private messages', 'grcmanager'),
            'Profile photos'                 => __('Profile photos', 'grcmanager'),
            'Purchases'                      => __('Purchases', 'grcmanager'),
            'Religions'                      => __('Religions', 'grcmanager'),
            'Salutations'                    => __('Salutations', 'grcmanager'),
            'Security questions and answers' => __('Security questions and answers', 'grcmanager'),
            'Sexual orientations'            => __('Sexual orientations', 'grcmanager'),
            'SMS messages'                   => __('SMS messages', 'grcmanager'),
            'Social media profiles'          => __('Social media profiles', 'grcmanager'),
            'Social security numbers'        => __('Social security numbers', 'grcmanager'),
            'Spoken languages'               => __('Spoken languages', 'grcmanager'),
            'Support tickets'                => __('Support tickets', 'grcmanager'),
            'Taxation records'               => __('Taxation records', 'grcmanager'),
            'Time zones'                     => __('Time zones', 'grcmanager'),
            'Travel plans'                   => __('Travel plans', 'grcmanager'),
            'Usernames'                      => __('Usernames', 'grcmanager'),
            'User website URLs'              => __('User website URLs', 'grcmanager'),
            'Vehicle details'                => __('Vehicle details', 'grcmanager'),
            'Website activity'               => __('Website activity', 'grcmanager'),
        ];
    }
}
