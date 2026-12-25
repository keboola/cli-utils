<?php

namespace Keboola\Console\Command;

use Keboola\ManageApi\Client;
use RuntimeException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Reads the IDs of all deleted, not yet purged projects from the cursor-paginated Manage API list.
 */
class DeletedProjectIdsFetcher
{
    private const PAGE_LIMIT = 100;

    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @return int[]
     */
    public function fetchNotPurged(OutputInterface $output): array
    {
        $projectIds = [];
        $after = null;

        do {
            $output->writeln(sprintf('Fetching deleted projects (%d so far)...', count($projectIds)));
            $page = ['limit' => self::PAGE_LIMIT];
            if ($after !== null) {
                $page['after'] = $after;
            }
            $response = $this->client->listDeletedProjects([
                'filter' => ['status' => 'deleted'],
                'page' => $page,
            ]);

            foreach ($response['data'] as $deletedProject) {
                if (($deletedProject['isPurged'] ?? false) === true) {
                    continue;
                }
                $id = $deletedProject['id'] ?? null;
                if (!is_int($id)) {
                    throw new RuntimeException('The Manage API returned a deleted project without an integer id.');
                }
                $projectIds[] = $id;
            }

            $output->writeln(sprintf(
                ' - got %d project(s), %d not yet purged so far',
                count($response['data']),
                count($projectIds),
            ));

            $next = $response['links']['next'];
            $previous = $after;
            $after = $next === null ? null : $this->cursorOf($next);
            if ($after !== null && $after === $previous) {
                throw new RuntimeException('The Manage API returned the same page cursor twice.');
            }
        } while ($after !== null);

        return $projectIds;
    }

    private function cursorOf(string $nextLink): string
    {
        parse_str((string) parse_url($nextLink, PHP_URL_QUERY), $query);
        $page = $query['page'] ?? null;
        $after = is_array($page) ? ($page['after'] ?? null) : null;
        if (!is_string($after) || $after === '') {
            throw new RuntimeException(sprintf('No page cursor in the next link "%s".', $nextLink));
        }

        return $after;
    }
}
