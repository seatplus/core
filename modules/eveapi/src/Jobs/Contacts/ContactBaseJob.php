<?php

declare(strict_types=1);

namespace Seatplus\Eveapi\Jobs\Contacts;

use Illuminate\Support\Collection;
use Seatplus\EsiClient\EsiClient;
use Seatplus\EsiSchema\EsiResult;
use Seatplus\Eveapi\Jobs\EsiJob;
use Seatplus\Eveapi\Services\Contacts\ProcessContactLabelsResponse;
use Seatplus\Eveapi\Services\Contacts\ProcessContactResponse;

abstract class ContactBaseJob extends EsiJob
{
    /** @return EsiResult<covariant array<object>> */
    abstract protected function fetchPage(EsiClient $esi, int $page): EsiResult;

    protected function handleProcessor(ProcessContactLabelsResponse|ProcessContactResponse $processor, EsiClient $esi): void
    {
        $responses = collect();
        $page = 1;

        do {
            $response = $this->fetchPage($esi, $page);
            $responses->push($response);
            $page++;
        } while ($page <= $response->pages);

        if ($processor instanceof ProcessContactResponse) {
            // Not skipped, because nothing else asks again for an affiliation that is still missing.
            $responses->each(fn (EsiResult $response) => $processor->queueAffiliations($response));
        }

        if ($responses->every(fn (EsiResult $response): bool => $response->isCachedLoad)) {
            return;
        }

        $knownIds = $responses->map(fn (EsiResult $response): Collection => $processor->execute($response));

        $processor->remove_old_entries($knownIds->flatten()->unique()->toArray());
    }
}
