<?php
/**
 * SPDX-License-Identifier: BSD-3-Clause
 * Copyright (c) 2026, Peeter Vois
 */

namespace MantisMcp;

use MantisMcp\Vendor\Yaml\Yaml;
use MantisMcp\Vendor\Yaml\Exception\ParseException;

/** Reads administrator-installed workflow guides. No caller-supplied path is opened. */
final class SkillCatalog {
    private const MAX_FILES = 512;
    private const MAX_BYTES = 16777216;
    private $root;

    public function __construct($root = null) {
        $this->root = $root === null ? dirname(__DIR__) . '/skills' : $root;
    }

    private static function loadYaml() {
        if (class_exists(Yaml::class, false)) {
            return;
        }
        $lib = dirname(__DIR__) . '/lib/';
        require_once $lib . 'deprecation-contracts/function.php';
        foreach (array('Exception/ExceptionInterface', 'Exception/RuntimeException', 'Exception/ParseException',
            'Exception/DumpException', 'Tag/TaggedValue', 'Unescaper', 'Escaper', 'ParserState',
            'Inline', 'Parser', 'Dumper', 'Yaml') as $class) {
            require_once $lib . 'yaml/' . $class . '.php';
        }
    }

    private static function bytes($path) {
        if (!is_file($path) || realpath($path) !== $path) {
            throw new ToolFailure('Skill file unavailable.');
        }
        $data = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($data === false || strlen($data) > self::MAX_BYTES) {
            throw new ToolFailure('Skill file unavailable.');
        }
        return $data;
    }

    private static function fingerprint($data) {
        return array('size' => strlen($data), 'digest' => 'sha256:' . hash('sha256', $data));
    }

    private static function guide($path, $name) {
        $data = self::bytes($path);
        if (strpos($data, "\0") !== false || !preg_match('//u', $data)
            || !preg_match('/\A(?:\xEF\xBB\xBF)?---[ \t]*\r?\n(.*?)^---[ \t]*\r?$(?:\n|\z)/ms', $data, $match)) {
            return null;
        }
        self::loadYaml();
        try {
            $fields = Yaml::parse($match[1], Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (ParseException $error) {
            return null;
        }
        if (!$fields instanceof \stdClass || !isset($fields->name, $fields->description)
            || $fields->name !== $name || preg_match_all('/./us', $name) > 64
            || !preg_match('/\A[\p{Ll}\p{Lo}\p{Lm}\p{N}]+(?:-[\p{Ll}\p{Lo}\p{Lm}\p{N}]+)*\z/u', $name)
            || !is_string($fields->description) || trim($fields->description) === ''
            || preg_match_all('/./us', $fields->description) > 1024 || json_encode($fields) === false) {
            return null;
        }
        // Bind the manifest to the same bytes as the declared frontmatter, even during replacement.
        return array('frontmatter' => $fields, 'guideFingerprint' => self::fingerprint($data));
    }

    /** Keys are paths relative to the installation's skill directory, never user input. */
    private function packages() {
        clearstatcache(true);
        $root = realpath($this->root);
        if ($root === false || is_link($this->root) || !is_dir($root)) {
            return array();
        }
        $entries = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static function($item) {
                $name = $item->getFilename();
                return $name[0] !== '.' && $name !== '__pycache__' && !$item->isLink()
                    && preg_match('//u', $name) && ($item->isDir() || ($item->isFile()
                        && !in_array(strtolower($item->getExtension()), array('pyc', 'pyo'), true)));
            }
        );
        $files = array();
        $guides = array();
        foreach (new \RecursiveIteratorIterator($entries) as $item) {
            $path = $item->getPathname();
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
            $files[$relative] = $path;
            if ($item->getFilename() === 'SKILL.md' && strpos($relative, '/') !== false) {
                $guides[dirname($relative)] = $path;
            }
        }
        ksort($files, SORT_STRING);
        ksort($guides, SORT_STRING);
        $packages = array();
        foreach ($guides as $id => $guide) {
            try {
                $metadata = self::guide($guide, basename($id));
            } catch (ToolFailure $error) {
                continue;
            }
            if ($metadata === null) {
                continue;
            }
            $members = array();
            $size = 0;
            $prefix = $id . '/';
            foreach ($files as $relative => $path) {
                if (strncmp($relative, $prefix, strlen($prefix)) !== 0) {
                    continue;
                }
                $length = @filesize($path);
                if ($length === false || $size + $length > self::MAX_BYTES || count($members) >= self::MAX_FILES) {
                    continue 2;
                }
                $size += $length;
                $members[substr($relative, strlen($prefix))] = $path;
            }
            $packages[$id] = $metadata + array('files' => $members);
        }
        return $packages;
    }

    private static function uri($id, $file) {
        return 'skill://' . implode('/', array_map('rawurlencode', explode('/', $id . '/' . $file)));
    }

    private static function resource($id, $file, $path) {
        $mime = array('md' => 'text/markdown', 'py' => 'text/x-python', 'yaml' => 'application/yaml',
            'yml' => 'application/yaml', 'json' => 'application/json', 'txt' => 'text/plain',
            'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'pdf' => 'application/pdf');
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $data = self::bytes($path);
        $result = array('uri' => self::uri($id, $file));
        $binary = isset($mime[$ext]) && (strpos($mime[$ext], 'image/') === 0 || $mime[$ext] === 'application/pdf');
        if (!$binary && strpos($data, "\0") === false && preg_match('//u', $data) === 1) {
            $result['text'] = $data;
            $result['mimeType'] = $mime[$ext] ?? 'text/plain';
        } else {
            $result['blob'] = base64_encode($data);
            $result['mimeType'] = $mime[$ext] ?? 'application/octet-stream';
        }
        return $result;
    }

    private static function manifest($id, $package) {
        $resources = array();
        $size = 0;
        foreach ($package['files'] as $file => $path) {
            $fingerprint = $file === 'SKILL.md' ? $package['guideFingerprint'] : self::fingerprint(self::bytes($path));
            $size += $fingerprint['size'];
            if ($size > self::MAX_BYTES) {
                throw new ToolFailure('Skill file set changed during discovery.');
            }
            $resources[] = array('uri' => self::uri($id, $file)) + $fingerprint;
        }
        return array('uri' => self::uri($id, 'SKILL.md'), 'frontmatter' => $package['frontmatter'],
            'resources' => $resources);
    }

    public function listSkills() {
        $skills = array();
        foreach ($this->packages() as $id => $package) {
            $skills[] = self::manifest($id, $package);
        }
        return $skills;
    }

    public function getSkill($uri) {
        foreach ($this->packages() as $id => $package) {
            if (self::uri($id, 'SKILL.md') === $uri) {
                return self::manifest($id, $package);
            }
        }
        throw new ToolFailure('Skill or file unavailable.');
    }

    public function listResources() {
        $resources = array();
        foreach ($this->packages() as $id => $package) {
            foreach ($package['files'] as $file => $path) {
                $uri = self::uri($id, $file);
                $entry = array('uri' => $uri, 'name' => (string) $file);
                if ($file === 'SKILL.md') {
                    $entry['name'] = $package['frontmatter']->name;
                    $entry['description'] = $package['frontmatter']->description;
                    $entry['mimeType'] = 'text/markdown';
                }
                $resources[$uri] = $entry;
            }
        }
        return array_values($resources);
    }

    public function readResource($uri) {
        foreach ($this->packages() as $id => $package) {
            foreach ($package['files'] as $file => $path) {
                if (self::uri($id, $file) === $uri) {
                    return self::resource($id, $file, $path);
                }
            }
        }
        throw new ToolFailure('Skill or file unavailable.');
    }


    public function tool(array $args) {
        $packages = $this->packages();
        if (!isset($args['skill'])) {
            if (isset($args['file'])) {
                throw new ToolFailure('Select a skill before requesting its file.');
            }
            $list = array();
            foreach ($packages as $id => $package) {
                $list[] = array('skill' => (string) $id, 'name' => $package['frontmatter']->name,
                    'description' => $package['frontmatter']->description);
            }
            return (object) array('skills' => $list);
        }

        $id = $args['skill'];
        $file = $args['file'] ?? 'SKILL.md';
        if (!isset($packages[$id]['files'][$file])) {
            throw new ToolFailure('Skill or file unavailable.');
        }
        $package = $packages[$id];
        $result = self::resource($id, $file, $package['files'][$file]);
        if (!isset($args['file']) || $file === 'SKILL.md') {
            $result['files'] = array_map('strval', array_keys($package['files']));
        }
        return (object) $result;
    }
}
