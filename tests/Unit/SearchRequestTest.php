<?php

declare(strict_types=1);

namespace Funphp\Elasticsearch\Tests\Unit;

use Funphp\Elasticsearch\Search\SearchApiNotFoundException;
use Funphp\Elasticsearch\Search\SearchParser;
use Funphp\Elasticsearch\Search\SearchRequest;
use PHPUnit\Framework\TestCase;

class SearchRequestTest extends TestCase
{
    private function request(): SearchRequest
    {
        return new SearchRequest(new FakeClient(), new SearchParser());
    }

    public function testBuildsSearchBody(): void
    {
        $result = $this->request()
            ->index('users')
            ->query(function ($query) {
                $query->term('status', 1);
            })
            ->from(20)
            ->size(10)
            ->source(['id', 'title'])
            ->sort(function ($sort) {
                $sort->sortBy('age', 'desc');
            })
            ->aggs(function ($aggs) {
                $aggs->valueCount('count', 'id');
            })
            ->search();

        self::assertSame('users', $result['index']);
        self::assertSame(20, $result['body']['from']);
        self::assertSame(10, $result['body']['size']);
        self::assertSame(['id', 'title'], $result['body']['_source']);
        self::assertSame(1, $result['body']['query']['term']['status']);
        self::assertSame('desc', $result['body']['sort'][0]['age']['order']);
        self::assertSame('id', $result['body']['aggs']['count']['value_count']['field']);
    }

    public function testSearchableIdIsStoredOnRequest(): void
    {
        $request = $this->request()->searchableId('abc');

        self::assertSame('abc', $request->searchableId);
    }

    public function testSearchByBodyPassesBodyAndIndex(): void
    {
        $result = $this->request()
            ->index('users')
            ->searchByBody(['query' => ['match_all' => (object) []]]);

        self::assertSame('users', $result['index']);
        self::assertEquals(['match_all' => (object) []], $result['body']['query']);
    }

    public function testBoolQuery(): void
    {
        $result = $this->request()
            ->index('users')
            ->query(function ($query) {
                $query->bool(function ($bool) {
                    $bool->must(function ($must) {
                        $must->range('age', function ($range) {
                            $range->gte(18);
                        });
                    })->mustNot(function ($mustNot) {
                        $mustNot->exists('deleted');
                    });
                });
            })
            ->search();

        self::assertSame(18, $result['body']['query']['bool']['must'][0]['range']['age']['gte']);
        self::assertSame('deleted', $result['body']['query']['bool']['must_not'][0]['exists']['field']);
    }

    public function testMatchPhraseAndPrefixBuilders(): void
    {
        $result = $this->request()
            ->index('users')
            ->query(function ($query) {
                $query->matchPhrase('title', function ($phrase) {
                    $phrase->query('hello world')->slop(1);
                });
                $query->matchPhrasePrefix('name', function ($prefix) {
                    $prefix->query('hel')->maxExpansions(10);
                });
            })
            ->search();

        self::assertSame('hello world', $result['body']['query']['match_phrase']['title']['query']);
        self::assertSame(1, $result['body']['query']['match_phrase']['title']['slop']);
        self::assertSame('hel', $result['body']['query']['match_phrase_prefix']['name']['query']);
        self::assertSame(10, $result['body']['query']['match_phrase_prefix']['name']['max_expansions']);
    }

    public function testNestedAndMultiMatchBuilders(): void
    {
        $result = $this->request()
            ->index('users')
            ->query(function ($query) {
                $query->nested('comments', function ($nested) {
                    $nested->query(function ($inner) {
                        $inner->term('comments.active', 1);
                    });
                });
                $query->multiMatch(function ($multi) {
                    $multi->query('hello')->fields(['title', 'body']);
                });
            })
            ->search();

        self::assertSame('comments', $result['body']['query']['nested']['path']);
        self::assertSame(1, $result['body']['query']['nested']['query']['term']['comments.active']);
        self::assertSame('hello', $result['body']['query']['multi_match']['query']);
        self::assertSame(['title', 'body'], $result['body']['query']['multi_match']['fields']);
    }

    public function testUnsupportedApiThrows(): void
    {
        $this->expectException(SearchApiNotFoundException::class);

        $this->request()->index('users')->unsupportedApi();
    }
}

class FakeClient
{
    public function search(array $params): array
    {
        return $params;
    }
}
