<?php

namespace App\Hub\Tickets;

/** Skrzynka pocztowa helpdesku. W testach zastępowana atrapą (app()->instance(Mailbox::class, …)). */
interface Mailbox
{
    /** UIDVALIDITY folderu: zmiana oznacza, że wcześniejsze UID nic już nie znaczą. */
    public function uidValidity(): int;

    /** Najwyższy UID w folderze (0 = pusty). */
    public function lastUid(): int;

    /** @return list<int> UID wiadomości większe niż $afterUid, rosnąco */
    public function uidsAfter(int $afterUid): array;

    /** @return list<int> UID wiadomości od podanego dnia */
    public function uidsSince(\DateTimeInterface $since): array;

    /** Surowa wiadomość RFC 822 (bez oznaczania jako przeczytana). */
    public function raw(int $uid): string;

    public function markSeen(int $uid): void;

    public function close(): void;
}
