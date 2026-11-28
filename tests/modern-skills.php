<?php
/**
 * SPDX-License-Identifier: BSD-3-Clause
 * Copyright (c) 2026, Peeter Vois
 */

use MantisMcp\ModernProtocol;

test_case('modern discovery advertises the Skills extension and coexists with legacy tools', function() {
    $reply = modern_request('server/discover');
    same(200, $reply->getStatusCode());
    $result = decoded($reply)->result;
    same('complete', $result->resultType);
    same(0, $result->ttlMs);
    same('private', $result->cacheScope);
    check(isset($result->capabilities->extensions->{ModernProtocol::EXTENSION}, $result->capabilities->resources));
    check(!isset($result->capabilities->extensions->{ModernProtocol::EXTENSION}->directoryRead));
    same('0.8.1', $result->_meta->{'io.modelcontextprotocol/serverInfo'}->version);
    check(in_array(ModernProtocol::VERSION, $result->supportedVersions, true));
    $legacy = decoded(send_request(rpc('tools/list')))->result;
    $modern = decoded(modern_request('tools/list'))->result;
    same(json_encode($legacy->tools), json_encode($modern->tools));
    same('private', $modern->cacheScope);
    check(!isset($legacy->resultType));
    same('complete', decoded(modern_request('tools/call', array('name' => 'ai_skills')))->result->resultType);
    same(array(), decoded(modern_request('resources/templates/list'))->result->resourceTemplates);
    same(-32601, decoded(modern_request('resources/directory/read'))->error->code);
    same(-32602, decoded(modern_request('skills/list', array('cursor' => 'unknown')))->error->code);
    same(-32602, decoded(modern_request('skills/get', array('uri' => 'skill://missing/SKILL.md')))->error->code);
    same(-32602, decoded(modern_request('resources/read', array('uri' => 'file:///unlisted')))->error->code);
    same(-32601, decoded(send_request(rpc('skills/list')))->error->code);
});

test_case('modern requests validate HTTP routing and metadata before dispatch', function() {
    foreach (array(array('Mcp-Method' => null), array('Mcp-Method' => 'resources/read'),
        array('MCP-Protocol-Version' => '2025-11-25'), array('MCP-Protocol-Version' => null),
        array('Mcp-Method' => array('tools/call', 'tools/call')), array('Mcp-Name' => 'other'),
        array('Mcp-Name' => null), array('Mcp-Name' => '=?base64?*?=')) as $headers) {
        $response = modern_request('tools/call', array('name' => 'mantis_get_current_user'), $headers);
        same(400, $response->getStatusCode());
        same(-32020, decoded($response)->error->code);
    }
    same(array(), $GLOBALS['test_mantis']['calls']);
    $encoded = modern_request('tools/call', array('name' => 'mantis_get_current_user'),
        array('Mcp-Name' => '=?base64?' . base64_encode('mantis_get_current_user') . '?='));
    same(1, decoded($encoded)->result->structuredContent->id);
    $unsupported = modern_request('server/discover', array(), array(), 'alice-key', '2099-01-01');
    same(400, $unsupported->getStatusCode());
    same(-32022, decoded($unsupported)->error->code);
    same('2099-01-01', decoded($unsupported)->error->data->requested);
    $bad = modern_request('skills/list', array('_meta' => (object) array(ModernProtocol::VERSION_META => ModernProtocol::VERSION)));
    same(-32602, decoded($bad)->error->code);
    $bad = modern_request('tools/call', array('name' => 'mantis_get_issue', 'arguments' => (object) array('issue_id' => 0)));
    same(true, decoded($bad)->result->isError);
    same('complete', decoded($bad)->result->resultType);
    $unknown = modern_request('tools/call', array('name' => 'unlisted'));
    same(-32602, decoded($unknown)->error->code);
});

test_case('all skill endpoints require the authenticated token owner before discovery or file reads', function() {
    foreach (array('server/discover', 'skills/list', 'skills/get', 'resources/list', 'resources/read', 'tools/call') as $method) {
        $params = array('name' => 'ai_skills', 'uri' => 'skill://example/SKILL.md');
        foreach (array(null, 'invalid-key', 'disabled-key') as $token) {
            $response = modern_request($method, $params, array(), $token);
            same(401, $response->getStatusCode());
            same('', (string) $response->getBody());
        }
    }
});

test_case('nested skills preserve their complete manifests and Unicode file names', function() {
    with_skill_fixture(function($root) {
        add_fixture_skill($root);
        $slug = 'õppe-juhis';
        $folder = $root . '/new-guide/' . $slug;
        mkdir($folder);
        $source = "---\r\nname: " . $slug . "\r\ndescription: Read the guide.\r\n---\r\nText.\r\n";
        file_put_contents($folder . '/SKILL.md', $source);
        file_put_contents($folder . '/näide.txt', 'example');
        $skills = new \MantisMcp\SkillCatalog($root);
        same(2, count($skills->listSkills()));
        $uri = 'skill://new-guide/' . rawurlencode($slug) . '/SKILL.md';
        $child = $skills->getSkill($uri);
        same($slug, $child['frontmatter']->name);
        $parent = $skills->getSkill('skill://new-guide/SKILL.md');
        check(in_array($child['resources'][0], $parent['resources'], true));
        same($source, $skills->readResource($uri)['text']);
        same('sha256:' . hash('sha256', $source), $child['resources'][0]['digest']);
        same('example', $skills->tool(array('skill' => 'new-guide/' . $slug, 'file' => 'näide.txt'))->text);
    });
});
