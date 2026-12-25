<?php

declare(strict_types=1);

namespace Keboola\Console\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Keboola\Console\Command\DeletedProjectIdsFetcher;
use Keboola\ManageApi\Client;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Output\NullOutput;

class DeletedProjectIdsFetcherTest extends TestCase
{
    /** @var list<array<mixed>> query of each request sent */
    private array $queries = [];

    public function testFollowsTheCursorToTheLastPageAndSkipsPurgedProjects(): void
    {
        $fetcher = $this->fetcher([
            $this->page([['id' => 1, 'isPurged' => false], ['id' => 2, 'isPurged' => true]], 'cursor-a'),
            $this->page([['id' => 3, 'isPurged' => false]], 'cursor-b'),
            $this->page([['id' => 4]], null),
        ]);

        $this->assertSame([1, 3, 4], $fetcher->fetchNotPurged(new NullOutput()));
        $filter = ['filter' => ['status' => 'deleted']];
        $this->assertSame([
            $filter + ['page' => ['limit' => '100']],
            $filter + ['page' => ['limit' => '100', 'after' => 'cursor-a']],
            $filter + ['page' => ['limit' => '100', 'after' => 'cursor-b']],
        ], $this->queries);
    }

    public function testNoDeletedProjects(): void
    {
        $this->assertSame([], $this->fetcher([$this->page([], null)])->fetchNotPurged(new NullOutput()));
    }

    public function testRepeatedCursorDoesNotLoopForever(): void
    {
        $fetcher = $this->fetcher([
            $this->page([['id' => 1]], 'same'),
            $this->page([['id' => 1]], 'same'),
        ]);

        $this->expectException(RuntimeException::class);
        $fetcher->fetchNotPurged(new NullOutput());
    }

    public function testProjectWithoutAnIdIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->fetcher([$this->page([['name' => 'x']], null)])->fetchNotPurged(new NullOutput());
    }

    /**
     * @param list<Response> $responses
     */
    private function fetcher(array $responses): DeletedProjectIdsFetcher
    {
        $mock = new MockHandler($responses);
        $handler = function ($request, array $options) use ($mock) {
            parse_str($request->getUri()->getQuery(), $query);
            $this->queries[] = $query;

            return $mock($request, $options);
        };

        return new DeletedProjectIdsFetcher(new Client([
            'url' => 'https://connection.example.test',
            'token' => 'test',
            'handler' => $handler,
        ]));
    }

    /**
     * @param list<array<string, mixed>> $projects
     */
    private function page(array $projects, ?string $after): Response
    {
        $url = 'https://connection.example.test/manage/deleted-projects?filter[status]=deleted&page[limit]=100';

        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'data' => $projects,
            'meta' => ['total' => count($projects), 'limit' => 100],
            'links' => ['self' => $url, 'first' => $url, 'next' => $after === null ? null : $url . '&page[after]=' . $after],
        ]));
    }
}
