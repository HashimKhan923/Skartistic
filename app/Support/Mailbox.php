<?php

namespace App\Support;

use App\Models\EmailAccount;

/** The few IMAP commands needed to find failure notices. The mailbox is opened read-only. */
class Mailbox
{
    /** @var resource */
    private $line;

    private int $n = 0;

    public function __construct(private EmailAccount $account) {}

    /** @return array{0: int, 1: int} the mailbox number and the number the next email will get */
    public function open(): array
    {
        $local = in_array($this->account->imap_host, ['127.0.0.1', 'localhost']);
        $at = ($local ? 'tcp' : 'ssl').'://'.$this->account->imap_host.':'.$this->account->imap_port;
        $this->line = @stream_socket_client($at, $code, $why, 10) ?: throw new \RuntimeException('The mailbox could not be reached: '.($why ?: 'no answer'));
        stream_set_timeout($this->line, 15);
        fgets($this->line);
        $quote = function (string $v): string {
            if (preg_match('/[\r\n\0]/', $v)) {
                throw new \RuntimeException('The user name or password has characters that cannot be used.');
            }

            return '"'.addcslashes($v, '"\\').'"';
        };
        $this->ask('LOGIN '.$quote($this->account->username).' '.$quote($this->account->password), 'The mailbox refused the user name or password.');
        $said = $this->ask('EXAMINE INBOX', 'The inbox could not be opened.');
        preg_match('/UIDVALIDITY (\d+)/', $said, $v);
        preg_match('/UIDNEXT (\d+)/', $said, $u);
        if (! $v || ! $u) {
            throw new \RuntimeException('The mailbox gave an answer that was not understood.');
        }

        return [(int) $v[1], (int) $u[1]];
    }

    /** @return array<int, int> */
    public function notices(int $after): array
    {
        $said = $this->ask('UID SEARCH UID '.($after + 1).':* OR FROM "mailer-daemon" FROM "postmaster"', 'The inbox could not be searched.');
        preg_match('/^\* SEARCH([\d ]*)/m', $said, $m);
        $ids = array_filter(array_map('intval', explode(' ', trim($m[1] ?? ''))), fn ($id) => $id > $after);
        sort($ids);

        return $ids;
    }

    public function message(int $uid): string
    {
        return $this->ask("UID FETCH $uid (BODY.PEEK[]<0.100000>)", 'A notice could not be read.');
    }

    private function ask(string $command, string $trouble): string
    {
        $tag = 'a'.++$this->n;
        fwrite($this->line, "$tag $command\r\n");
        $all = '';
        while (($row = fgets($this->line)) !== false) {
            if (str_starts_with($row, $tag.' ')) {
                return str_starts_with($row, $tag.' OK') ? $all : throw new \RuntimeException($trouble);
            }
            $all .= $row;
            if (preg_match('/\{(\d+)\}\r\n$/', $row, $m)) {
                $all .= stream_get_contents($this->line, (int) $m[1]);
            }
            if (strlen($all) > 2_000_000) {
                break;
            }
        }
        throw new \RuntimeException('The mailbox stopped answering.');
    }

    public function close(): void
    {
        if (is_resource($this->line ?? null)) {
            @fwrite($this->line, "z LOGOUT\r\n");
            fclose($this->line);
        }
    }
}
