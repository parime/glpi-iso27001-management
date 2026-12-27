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

namespace GlpiPlugin\Grcmanager\Services\AiSystem;

/**
 * Issue #1825 : catalogue livré des outils d'IA connus, rapproché de l'inventaire logiciel de GLPI
 * (Usages d'IA repérés). Recopié dans la table du catalogue à l'installation, puis modifiable par
 * l'administrateur dans la configuration du plugin (onglet Parc) ; « Rétablir le catalogue livré »
 * ajoute les entrées manquantes sans toucher aux autres.
 *
 * Termes : noms de logiciels tels que l'inventaire les remonte, comparés après normalisation
 * (minuscules, sans accents ni ponctuation) mot pour mot dans le nom du logiciel ; un terme
 * commençant par « = » exige le nom entier (noms courts ou courants : « =Cursor »). Seuls des noms
 * de produits publics sont cités ; aucune donnée n'est envoyée à l'extérieur.
 */
final class AiToolCatalogDefaults
{
    /**
     * @var list<array{name: string, vendor: string, kind: string, terms: list<string>}>
     */
    public const TOOLS = [
        ['name' => 'ChatGPT', 'vendor' => 'OpenAI', 'kind' => 'assistant', 'terms' => ['ChatGPT']],
        ['name' => 'Codex CLI', 'vendor' => 'OpenAI', 'kind' => 'agent', 'terms' => ['Codex CLI', '@openai/codex']],
        ['name' => 'Claude', 'vendor' => 'Anthropic', 'kind' => 'assistant', 'terms' => ['=Claude', 'Claude Desktop']],
        [
            'name' => 'Claude Code', 'vendor' => 'Anthropic', 'kind' => 'agent',
            'terms' => ['Claude Code', '@anthropic-ai/claude-code'],
        ],
        [
            'name' => 'Microsoft Copilot', 'vendor' => 'Microsoft', 'kind' => 'assistant',
            'terms' => ['Microsoft Copilot', '=Copilot'],
        ],
        ['name' => 'GitHub Copilot', 'vendor' => 'GitHub', 'kind' => 'assistant', 'terms' => ['GitHub Copilot']],
        ['name' => 'Gemini', 'vendor' => 'Google', 'kind' => 'assistant', 'terms' => ['Google Gemini', '=Gemini']],
        [
            'name' => 'Gemini CLI', 'vendor' => 'Google', 'kind' => 'agent',
            'terms' => ['Gemini CLI', '@google/gemini-cli'],
        ],
        [
            'name' => 'Le Chat', 'vendor' => 'Mistral AI', 'kind' => 'assistant',
            'terms' => ['Mistral Le Chat', '=Le Chat'],
        ],
        ['name' => 'Perplexity', 'vendor' => 'Perplexity AI', 'kind' => 'assistant', 'terms' => ['Perplexity']],
        [
            'name' => 'Amazon Q Developer', 'vendor' => 'Amazon Web Services', 'kind' => 'assistant',
            'terms' => ['Amazon Q'],
        ],
        ['name' => 'Tabnine', 'vendor' => 'Tabnine', 'kind' => 'assistant', 'terms' => ['Tabnine']],
        ['name' => 'Cursor', 'vendor' => 'Anysphere', 'kind' => 'agent', 'terms' => ['=Cursor', 'Cursor AI']],
        ['name' => 'Windsurf', 'vendor' => 'Windsurf', 'kind' => 'agent', 'terms' => ['Windsurf', 'Codeium']],
        ['name' => 'Aider', 'vendor' => 'Aider', 'kind' => 'agent', 'terms' => ['aider-chat', '=Aider']],
        ['name' => 'Ollama', 'vendor' => 'Ollama', 'kind' => 'local_model', 'terms' => ['Ollama']],
        ['name' => 'LM Studio', 'vendor' => 'Element Labs', 'kind' => 'local_model', 'terms' => ['LM Studio']],
        ['name' => 'GPT4All', 'vendor' => 'Nomic AI', 'kind' => 'local_model', 'terms' => ['GPT4All']],
        ['name' => 'Jan', 'vendor' => 'Menlo Research', 'kind' => 'local_model', 'terms' => ['=Jan', 'Jan AI']],
        ['name' => 'llama.cpp', 'vendor' => 'ggml', 'kind' => 'local_model', 'terms' => ['llama.cpp']],
        ['name' => 'AnythingLLM', 'vendor' => 'Mintplex Labs', 'kind' => 'local_model', 'terms' => ['AnythingLLM']],
        ['name' => 'Open WebUI', 'vendor' => 'Open WebUI', 'kind' => 'local_model', 'terms' => ['Open WebUI']],
        [
            'name' => 'Model Context Protocol (MCP)', 'vendor' => '', 'kind' => 'mcp_server',
            'terms' => ['MCP server', '@modelcontextprotocol'],
        ],
    ];
}
