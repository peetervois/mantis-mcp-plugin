<?php
/**
 * SPDX-License-Identifier: BSD-3-Clause
 * Copyright (c) 2026, Peeter Vois
 */

use MantisMcp\Protocol;
use MantisMcp\SkillCatalog;
use MantisMcp\Tools;

function with_skill_fixture(callable $test) {
    $root = sys_get_temp_dir() . '/mantis-skills-' . bin2hex(random_bytes(12));
    mkdir($root, 0700);
    try {
        $test($root);
    } finally {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isLink() || !$item->isDir()) { unlink($item->getPathname()); }
            else { rmdir($item->getPathname()); }
        }
        rmdir($root);
    }
}

function add_fixture_skill($root) {
    $folder = $root . '/new-guide';
    mkdir($folder . '/scripts', 0700, true);
    $text = "---\nname: new-guide\ndescription: >-\n  Inspect any\n  project.\n"
        . "metadata:\n  labels: [one, two]\n  empty: {}\n---\n\nRead the project.\n";
    file_put_contents($folder . '/SKILL.md', $text);
    file_put_contents($folder . '/scripts/example.py', "print('example')\n");
    file_put_contents($folder . '/binary sample.bin', "\0\xff\x12");
    return $text;
}

test_case('ai_skills discovers an installed guide and reads the original files', function() {
    with_skill_fixture(function($root) {
        $catalog = new SkillCatalog($root);
        $protocol = new Protocol(new Tools(false), function() { throw new RuntimeException('Unexpected REST call'); }, $catalog);
        $read = function($args = array()) use ($protocol) {
            $response = $protocol->handle(tool_call('ai_skills', (object) $args));
            same(false, $response['result']['isError']);
            return $response['result']['structuredContent'];
        };
        same(array(), $read()->skills);
        $source = add_fixture_skill($root);
        same('new-guide', $read()->skills[0]['skill']);
        same('Inspect any project.', $read()->skills[0]['description']);
        $guide = $read(array('skill' => 'new-guide'));
        same($source, $guide->text);
        same(array('SKILL.md', 'binary sample.bin', 'scripts/example.py'), $guide->files);
        same("print('example')\n", $read(array('skill' => 'new-guide', 'file' => 'scripts/example.py'))->text);
        same("\0\xff\x12", base64_decode($read(array('skill' => 'new-guide', 'file' => 'binary sample.bin'))->blob, true));
        file_put_contents($root . '/new-guide/SKILL.md', str_replace('project.', 'attachment.', $source));
        same('Inspect any attachment.', $read()->skills[0]['description']);
        unlink($root . '/new-guide/SKILL.md');
        same(array(), $read()->skills);
    });
});

test_case('skill lookup is confined to published files of valid local guides', function() {
    with_skill_fixture(function($root) {
        add_fixture_skill($root);
        mkdir($root . '/broken');
        file_put_contents($root . '/broken/SKILL.md', "---\nname: different\ndescription: wrong folder\n---\n");
        file_put_contents($root . '/new-guide/.private', 'private');
        symlink($root . '/broken/SKILL.md', $root . '/new-guide/link.md');
        symlink($root . '/broken', $root . '/new-guide/nested-link');
        $catalog = new SkillCatalog($root);
        same(1, count($catalog->tool(array())->skills));
        foreach (array('../broken/SKILL.md', '%2e%2e/hidden', '.private', 'link.md', 'nested-link/SKILL.md') as $file) {
            try {
                $catalog->tool(array('skill' => 'new-guide', 'file' => $file));
                throw new RuntimeException('Unknown skill file accepted');
            } catch (\MantisMcp\ToolFailure $error) {
                same('Skill or file unavailable.', $error->getMessage());
            }
        }
    });
});

test_case('skill discovery is a read-only authenticated tool', function() {
    $defs = decoded(send_request(rpc('tools/list')))->result->tools;
    $tools = array_column($defs, null, 'name');
    same(true, $tools['ai_skills']->annotations->readOnlyHint);
    $reply = decoded(send_request(tool_call('ai_skills')))->result;
    same(false, $reply->isError);
    check(is_array($reply->structuredContent->skills));
    foreach (array(null, 'invalid-key') as $token) {
        $denied = send_request(tool_call('ai_skills'), $token);
        same(401, $denied->getStatusCode());
        same('', (string) $denied->getBody());
    }
});

test_case('issue tools point clients to the workflow guide catalog', function() {
    $GLOBALS['test_mantis']['writes'] = true;
    $tools = array_column(decoded(send_request(rpc('tools/list')))->result->tools, null, 'name');
    foreach (array('mantis_list_issues', 'mantis_get_issue', 'mantis_create_issue', 'mantis_set_relationship') as $name) {
        check(strpos($tools[$name]->description, 'ai_skills') !== false, $name . ' should point to ai_skills');
    }
});

test_case('clients can discover the project guide when starting an issue in a fresh conversation', function() {
    $guide = 'mantis-find-project-resources';
    $legacy = decoded(send_request(rpc('initialize', (object) array(
        'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(),
        'clientInfo' => (object) array('name' => 'test', 'version' => '1')))))->result;
    $modern = decoded(modern_request('server/discover'))->result;
    foreach (array($legacy, $modern) as $discovery) {
        check(strpos($discovery->instructions, $guide) !== false, 'Discovery should name the project guide');
    }
    $tools = array_column(decoded(send_request(rpc('tools/list')))->result->tools, null, 'name');
    foreach (array('mantis_get_issue', 'mantis_get_project') as $name) {
        check(strpos($tools[$name]->description, $guide) !== false, $name . ' should name the project guide');
    }
});
