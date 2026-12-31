<?php

/*
 * MIT License
 *
 * Copyright (c) 2019, 2020, 2021 Felix Huber
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

namespace Seatplus\Web\Services\Mails;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Seatplus\EsiClient\EsiClient;
use Seatplus\Eveapi\Models\Mail\Mail;
use Seatplus\Web\Services\GetIdsFromNamesService;

class EveMailService
{
    private readonly Collection $namesToResolve;

    public function __construct(private readonly Mail $mail)
    {
        $this->namesToResolve = collect();
    }

    public static function make(Mail $mail): self
    {
        return new self($mail);
    }

    /** @return Collection<int, array<mixed>> */
    public function getThreads(EsiClient $esi): Collection
    {
        $clean_body = $this->stripTags($this->mail->body ?? __('mail body has not been fetched yet.'));

        // now split the clean body into threads
        return collect(explode('--------------------------------<br>', $clean_body))
            ->map(fn (string $mail, int $index) => $index === 0 ? $this->handleFirstMail($mail) : $this->handleMail($mail))
            ->pipe(function (Collection $collection) use ($esi) {
                $resolved_names = $this->resolveNames($esi);

                return $collection->map(fn (array $mail, int $index) => $index === 0 ? $mail : $this->enrichMail($mail, $resolved_names));
            });
    }

    private function stripTags(string $message): string
    {
        $body = mb_convert_encoding($message, 'HTML-ENTITIES', 'UTF-8');

        // An allowed tag would keep its attributes, and these can run scripts or hide further tags.
        return collect(preg_split('~<br\b[^>]*>~i', $body))
            ->map(fn (string $line) => str_replace(['<', '>'], ['&lt;', '&gt;'], strip_tags($line)))
            ->implode('<br>');
    }

    private function handleFirstMail(string $mail): array
    {
        return [
            'from' => ['id' => $this->mail->from],
            'recipients' => $this->mail->recipients->pluck('receivable_id')->map(fn (mixed $receivable_id) => ['id' => $receivable_id]),
            'timestamp' => carbon($this->mail->timestamp),
            'subject' => $this->mail->subject,
            'body' => $mail,
        ];
    }

    private function handleMail(string $mail): array
    {
        $mail = $this->stripTags($mail);

        $message = explode('<br>', $mail, 5);

        return [
            'from' => $this->getSender($message[1]),
            'recipients' => $this->getRecipients($message[3]),
            'timestamp' => Date::createFromFormat('Y.m.d H:i', Str::after($message[2], 'Sent: ')),
            'subject' => $message[0],
            'body' => $message[4],
        ];
    }

    private function getSender(string $sender): string
    {
        $sender = Str::after($sender, 'From: ');

        $this->namesToResolve->push($sender);

        return $sender;
    }

    private function getRecipients(string $recipients): array
    {
        $recipients = explode(', ', Str::beforeLast(Str::after($recipients, 'To: '), ','));

        $this->namesToResolve->push(...$recipients);

        return $recipients;
    }

    /** @return Collection<int, object> */
    private function resolveNames(EsiClient $esi): Collection
    {
        return GetIdsFromNamesService::make()->execute($esi, $this->namesToResolve->flatten()->unique()->toArray());
    }

    private function enrichMail(array $mail, Collection $resolved_names): array
    {
        $mail['from'] = $resolved_names->firstWhere('name', $mail['from']);

        $mail['recipients'] = collect($mail['recipients'])
            ->map(fn (string $recipient) => (array) $resolved_names->firstWhere('name', $recipient))
            ->filter()
            ->toArray();

        return $mail;
    }
}
