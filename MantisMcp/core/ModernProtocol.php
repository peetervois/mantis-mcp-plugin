<?php
/**
 * SPDX-License-Identifier: BSD-3-Clause
 * Copyright (c) 2026, Peeter Vois
 */

namespace MantisMcp;

/** The per-request HTTP protocol introduced in July 2026, sharing the legacy tool dispatcher. */
final class ModernProtocol {
    const VERSION = '2026-07-28';
    const EXTENSION = 'io.modelcontextprotocol/skills';
    const VERSION_META = 'io.modelcontextprotocol/protocolVersion';
    const CLIENT_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    private const CACHE = array('resultType' => 'complete', 'ttlMs' => 0, 'cacheScope' => 'private');

    public static function matches($request, $message) {
        $header = $request->getHeaderLine('MCP-Protocol-Version');
        return $header === self::VERSION || isset($message->params->_meta->{self::VERSION_META})
            || ($message->method ?? null) === 'server/discover'
            || ($request->hasHeader('Mcp-Method') && !in_array($header, Protocol::SUPPORTED_VERSIONS, true));
    }

    private static function versions() {
        return array_merge(array(self::VERSION), Protocol::SUPPORTED_VERSIONS);
    }

    private static function headerEquals($request, $name, $expected) {
        $values = $request->getHeader($name);
        if (count($values) !== 1 || !is_string($expected)) {
            return false;
        }
        $value = $values[0];
        if (!preg_match('/\A[!-~](?:[ \t!-~]*[!-~])?\z/D', $value)) {
            return false;
        }
        if ($name === 'Mcp-Name' && preg_match('/\A=\?base64\?(.*)\?=\z/D', $value, $match)) {
            $value = base64_decode($match[1], true);
            if ($value === false || base64_encode($value) !== $match[1]) {
                return false;
            }
        }
        return $value === $expected;
    }

    private static function validHeaders($request, $message, $version) {
        if (!self::headerEquals($request, 'MCP-Protocol-Version', $version)
            || !self::headerEquals($request, 'Mcp-Method', $message->method)) {
            return false;
        }
        switch ($message->method) {
            case 'tools/call':
            case 'prompts/get':
                return self::headerEquals($request, 'Mcp-Name', $message->params->name ?? null);
            case 'resources/read':
                return self::headerEquals($request, 'Mcp-Name', $message->params->uri ?? null);
        }
        return !$request->hasHeader('Mcp-Name')
            || self::headerEquals($request, 'Mcp-Name', $message->params->uri ?? $message->params->name ?? null);
    }

    public static function error($id, $code, $message) {
        $reply = Protocol::error($id, $code, $message);
        if (!is_string($id) && !is_int($id)) {
            unset($reply['id']);
        }
        return $reply;
    }

    public static function handle($request, $message, Protocol $tools, SkillCatalog $skills) {
        $id = $message->id ?? null;
        if (!$message instanceof \stdClass || ($message->jsonrpc ?? null) !== '2.0'
            || !is_string($message->method ?? null) || $message->method === ''
            || (!is_string($id) && !is_int($id))) {
            return self::error($id, -32600, 'Invalid JSON-RPC request.');
        }
        $params = $message->params ?? null;
        $meta = $params->_meta ?? null;
        $version = $meta->{self::VERSION_META} ?? null;
        if (!self::validHeaders($request, $message, $version)) {
            return self::error($id, -32020, 'Required MCP request headers are missing or inconsistent.');
        }
        if ($version !== self::VERSION) {
            $reply = self::error($id, -32022, 'Unsupported protocol version.');
            $reply['error']['data'] = array('supported' => self::versions(), 'requested' => $version);
            return $reply;
        }
        if (!(($meta->{self::CLIENT_CAPABILITIES} ?? null) instanceof \stdClass)) {
            return self::error($id, -32602, 'Client capabilities are required.');
        }

        switch ($message->method) {
            case 'server/discover':
                $result = self::CACHE + array(
                    'supportedVersions' => self::versions(),
                    'capabilities' => array('tools' => new \stdClass(), 'resources' => new \stdClass(),
                        'extensions' => (object) array(self::EXTENSION => new \stdClass())),
                    '_meta' => (object) array('io.modelcontextprotocol/serverInfo' => (object) array(
                        'name' => 'mantis-mcp-plugin', 'version' => Protocol::VERSION)),
                    'instructions' => 'Use skills/list to find server workflow guides. For attached screenshots, '
                        . 'load skill://mantis-download-attachments/SKILL.md when available. ' . Protocol::INSTRUCTIONS,
                );
                break;
            case 'tools/list':
            case 'tools/call':
                $reply = $tools->handle($message, true);
                if (isset($reply['result'])) {
                    $reply['result'] += $message->method === 'tools/list' ? self::CACHE : array('resultType' => 'complete');
                }
                return $reply;
            case 'skills/list':
            case 'resources/list':
            case 'resources/templates/list':
                if (property_exists($params, 'cursor') && $params->cursor !== '') {
                    return self::error($id, -32602, 'Invalid cursor.');
                }
                try {
                    if ($message->method === 'skills/list') {
                        $result = array('skills' => $skills->listSkills());
                    } elseif ($message->method === 'resources/list') {
                        $result = array('resources' => $skills->listResources());
                    } else {
                        $result = array('resourceTemplates' => array());
                    }
                } catch (ToolFailure $error) {
                    return self::error($id, -32603, 'Skill catalog unavailable.');
                }
                $result += self::CACHE;
                break;
            case 'skills/get':
            case 'resources/read':
                if (!is_string($params->uri ?? null)) {
                    return self::error($id, -32602, 'A resource URI is required.');
                }
                try {
                    $result = $message->method === 'skills/get'
                        ? array('skill' => $skills->getSkill($params->uri))
                        : array('contents' => array($skills->readResource($params->uri)));
                } catch (ToolFailure $error) {
                    return self::error($id, -32602, 'Skill or resource unavailable.');
                }
                $result += self::CACHE;
                break;
            default:
                return self::error($id, -32601, 'Method not found.');
        }
        return array('jsonrpc' => '2.0', 'id' => $id, 'result' => $result);
    }
}
