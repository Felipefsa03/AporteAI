<?php

declare(strict_types=1);

namespace App\Domain\Skill;

final class KnowledgeBase
{
    /** @param list<array{title:string,content:string,version:string}> $documents */
    public function __construct(private readonly array $documents = [])
    {
    }

    /** @return list<array{title:string,content:string,version:string}> */
    public function search(string $query, int $limit = 3): array
    {
        $normalized = mb_strtolower(trim($query));
        if ($normalized === '') {
            return [];
        }

        $results = [];
        foreach ($this->documents as $document) {
            if (str_contains(mb_strtolower($document['content']), $normalized)
                || str_contains(mb_strtolower($document['title']), $normalized)) {
                $results[] = $document;
                if (count($results) >= $limit) {
                    break;
                }
            }
        }

        return $results;
    }
}
