<?php

namespace Tests\Feature\Site\Concerns;

use Illuminate\Testing\TestResponse;

trait OpensPagesInABrowser
{
    /** Does what resources/js/reader-count.js does after a page has loaded: posts to the address printed on <body>. */
    protected function runPageScript(TestResponse $page, string $agent): ?TestResponse
    {
        if (! preg_match('/<body[^>]*\bdata-seen="([^"]+)"/', (string) $page->getContent(), $seen)) {
            return null;
        }
        preg_match('/<body[^>]*\bdata-seen-story="(\d+)"/', (string) $page->getContent(), $story);

        return $this->post(html_entity_decode($seen[1]), isset($story[1]) ? ['story' => $story[1]] : [], ['User-Agent' => $agent]);
    }
}
