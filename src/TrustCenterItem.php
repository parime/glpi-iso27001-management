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

namespace GlpiPlugin\Grcmanager;

use Document;
use GlpiPlugin\Grcmanager\Compat\Base\TrustCenterItemBase;
use GlpiPlugin\Grcmanager\Services\Policy\PolicyLifecycle;
use GlpiPlugin\Grcmanager\Services\Questionnaire\AnswerLibraryRules;
use GlpiPlugin\Grcmanager\Services\TrustCenter\TrustCenterRules as Rules;
use Session;

/**
 * Issue #874 : élément de la page de confiance, choisi un par un (certificat, résumé de la SoA,
 * politique approuvée, réponse validée de la bibliothèque des questionnaires #544, document).
 *
 * Créé non publié et réservé par défaut (accord de confidentialité) : rien n'apparaît sur la page
 * publique sans une publication explicite. Une politique qui n'est plus approuvée, une réponse qui
 * n'est plus validée ou un certificat expiré disparaissent d'eux-mêmes de la page. Les adresses de
 * téléchargement utilisent une clé aléatoire (public_key), jamais l'identifiant.
 */
class TrustCenterItem extends TrustCenterItemBase
{
    public const RIGHTNAME = SectionRights::ORGANISATION;

    public static function getTypeName($nb = 0)
    {
        return _n('Trust center element', 'Trust center elements', $nb, 'grcmanager');
    }

    public static function getIcon()
    {
        return 'ti ti-world-check';
    }

    /**
     * @return array<string, string>
     */
    public static function getKinds(): array
    {
        return [
            Rules::KIND_CERTIFICATE => __('Certificate', 'grcmanager'),
            Rules::KIND_SOA_SUMMARY => __('Summary of the statement of applicability', 'grcmanager'),
            Rules::KIND_POLICY      => __('Policy', 'grcmanager'),
            Rules::KIND_ANSWER      => __('Questionnaire answer', 'grcmanager'),
            Rules::KIND_DOCUMENT    => __('Document', 'grcmanager'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getKindIcons(): array
    {
        return [
            Rules::KIND_CERTIFICATE => 'ti-certificate',
            Rules::KIND_SOA_SUMMARY => 'ti-list-check',
            Rules::KIND_POLICY      => 'ti-file-certificate',
            Rules::KIND_ANSWER      => 'ti-message-check',
            Rules::KIND_DOCUMENT    => 'ti-file-text',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    public function prepareInputForAdd($input)
    {
        $kind = Rules::normalizeKind($input['kind'] ?? null);
        if ($kind === null) {
            return $this->refuse(__('Choose the kind of element.', 'grcmanager'));
        }
        $clean = [
            'entities_id'  => (int) ($input['entities_id'] ?? Session::getActiveEntity()),
            'kind'         => $kind,
            'name'         => Rules::cleanText($input['name'] ?? '', Rules::MAX_NAME),
            'description'  => Rules::cleanText($input['description'] ?? '', Rules::MAX_DESCRIPTION),
            'audience'     => Rules::normalizeAudience($input['audience'] ?? null),
            'itemtype'     => '',
            'items_id'     => 0,
            'documents_id' => 0,
            'issuer'       => '',
            'public_key'   => Rules::generateKey(),
            'is_published' => 0,
        ];
        $documentId = (int) ($input['documents_id'] ?? 0);
        if ($documentId > 0) {
            $document = new Document();
            if (!$document->getFromDB($documentId) || !$document->can($documentId, READ)) {
                return $this->refuse(__('The document cannot be found or you cannot read it.', 'grcmanager'));
            }
            $clean['documents_id'] = $documentId;
            if ($clean['name'] === '' && $kind === Rules::KIND_DOCUMENT) {
                $clean['name'] = Rules::cleanText($document->fields['name'] ?? '', Rules::MAX_NAME);
            }
        }
        switch ($kind) {
            case Rules::KIND_CERTIFICATE:
                $clean['issuer'] = Rules::cleanText($input['issuer'] ?? '', Rules::MAX_NAME);
                $date = (string) ($input['date_expiration'] ?? '');
                if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1) {
                    $clean['date_expiration'] = $date;
                }
                break;
            case Rules::KIND_SOA_SUMMARY:
                if ($clean['name'] === '') {
                    $clean['name'] = __('Summary of the statement of applicability', 'grcmanager');
                }
                break;
            case Rules::KIND_POLICY:
                $policy = new Policy();
                $policyId = (int) ($input['items_id'] ?? 0);
                if (
                    !$policy->getFromDB($policyId) || !$policy->can($policyId, READ)
                    || ($policy->fields['status'] ?? '') !== PolicyLifecycle::STATUS_APPROVED
                ) {
                    return $this->refuse(__('Choose an approved policy.', 'grcmanager'));
                }
                $clean['itemtype'] = Policy::class;
                $clean['items_id'] = $policyId;
                $clean['name'] = $clean['name'] !== '' ? $clean['name']
                    : Rules::cleanText($policy->fields['title'] ?? '', Rules::MAX_NAME);
                break;
            case Rules::KIND_ANSWER:
                $answer = new QuestionnaireAnswer();
                $answerId = (int) ($input['items_id'] ?? 0);
                if (
                    !$answer->getFromDB($answerId) || !$answer->can($answerId, READ)
                    || ($answer->fields['status'] ?? '') !== AnswerLibraryRules::STATUS_VALIDATED
                ) {
                    return $this->refuse(__('Choose a validated answer of the library.', 'grcmanager'));
                }
                $clean['itemtype'] = QuestionnaireAnswer::class;
                $clean['items_id'] = $answerId;
                $clean['name'] = $clean['name'] !== '' ? $clean['name']
                    : Rules::cleanText($answer->fields['name'] ?? '', Rules::MAX_NAME);
                break;
            case Rules::KIND_DOCUMENT:
                if ($clean['documents_id'] === 0) {
                    return $this->refuse(__('Choose the document to offer.', 'grcmanager'));
                }
                break;
        }
        if ($clean['name'] === '') {
            return $this->refuse(__('The name is mandatory.', 'grcmanager'));
        }

        return $clean;
    }

    /**
     * Seuls la publication et le public visé changent après la création.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function prepareInputForUpdate($input)
    {
        $clean = ['id' => (int) ($input['id'] ?? 0)];
        if (array_key_exists('audience', $input)) {
            $clean['audience'] = Rules::normalizeAudience($input['audience']);
        }
        if (array_key_exists('is_published', $input)) {
            $clean['is_published'] = empty($input['is_published']) ? 0 : 1;
            if ($clean['is_published'] === 1) {
                $clean['users_id'] = (int) Session::getLoginUserID();
                $clean['date_publication'] = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
            }
        }

        return $clean;
    }

    public function post_addItem()
    {
        AuditLog::record('create', self::class, $this->getID(), 0, 'success', [
            'kind' => $this->fields['kind'], 'audience' => $this->fields['audience'],
        ]);
    }

    public function post_updateItem($history = true)
    {
        $changes = array_intersect($this->updates, ['is_published', 'audience']);
        if ($changes !== []) {
            AuditLog::record('update', self::class, $this->getID(), 0, 'success', [
                'is_published' => (int) $this->fields['is_published'], 'audience' => $this->fields['audience'],
            ]);
        }
    }

    public function post_purgeItem()
    {
        AuditLog::record('purge', self::class, $this->getID(), 0, 'success', [
            'kind' => $this->fields['kind'],
        ], (int) $this->fields['entities_id']);
    }

    /**
     * La source de l'élément est-elle toujours valable (politique approuvée, réponse validée,
     * document présent) ? Lue sans session : la page publique n'en a pas.
     *
     * @param array<string, mixed> $row
     */
    public static function sourceValid(array $row): bool
    {
        if ((int) ($row['documents_id'] ?? 0) > 0 && self::documentPath((int) $row['documents_id']) === null) {
            return false;
        }

        return match ((string) ($row['kind'] ?? '')) {
            Rules::KIND_POLICY => ($policy = self::source($row)) !== null
                && ($policy['status'] ?? '') === PolicyLifecycle::STATUS_APPROVED,
            Rules::KIND_ANSWER => ($answer = self::source($row)) !== null
                && ($answer['status'] ?? '') === AnswerLibraryRules::STATUS_VALIDATED,
            default            => true,
        };
    }

    /**
     * Champs de la politique ou de la réponse liée, ou null.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public static function source(array $row): ?array
    {
        $class = match ((string) ($row['itemtype'] ?? '')) {
            Policy::class              => Policy::class,
            QuestionnaireAnswer::class => QuestionnaireAnswer::class,
            default                    => null,
        };
        if ($class === null) {
            return null;
        }
        $source = new $class();

        return $source->getFromDB((int) ($row['items_id'] ?? 0)) ? $source->fields : null;
    }

    /**
     * Chemin du fichier d'un document GLPI, ou null s'il n'existe plus.
     */
    public static function documentPath(int $documentId): ?string
    {
        $document = new Document();
        if ($documentId <= 0 || !$document->getFromDB($documentId) || !empty($document->fields['is_deleted'])) {
            return null;
        }
        $relative = (string) ($document->fields['filepath'] ?? '');
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }
        $path = GLPI_DOC_DIR . '/' . $relative;

        return is_file($path) ? $path : null;
    }

    /**
     * @return false
     */
    private function refuse(string $message): bool
    {
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);

        return false;
    }
}
