<?php

namespace App\Services;

class PdfUnlock
{
    public function unlock(string $binary): string
    {
        if (! str_contains($binary, '/Encrypt')) {
            return $binary;
        }

        if (! preg_match('/\/Encrypt (\d+) (\d+) R\/ID\[<([0-9A-Fa-f]+)>/', $binary, $trailer)) {
            return $binary;
        }

        $encryptId = (int) $trailer[1];
        if (! preg_match('/'.$encryptId.' 0 obj\s*<<(.*?)>>/s', $binary, $dictMatch)) {
            return $binary;
        }

        $dict = $dictMatch[1];
        if (! str_contains($dict, '/R 3') || ! str_contains($dict, '/Length 128')) {
            return $binary;
        }

        $oAt = strpos($dict, '/O(');
        $uAt = strpos($dict, '/U(');
        if ($oAt === false || $uAt === false || ! preg_match('/\/P (-?\d+)/', $dict, $permission)) {
            return $binary;
        }

        [$oLiteral] = $this->readLiteral($dict, $oAt + 3);
        $owner = $this->pdfString($oLiteral);
        $id = hex2bin($trailer[3]);
        $fileKey = $this->fileKey($owner, (int) $permission[1], $id);
        if ($fileKey === null) {
            return $binary;
        }

        return $this->decryptStreams($binary, $fileKey, $encryptId);
    }

    private function fileKey(string $owner, int $permission, string $id): ?string
    {
        if (strlen($owner) < 32 || strlen($id) !== 16) {
            return null;
        }

        $hash = md5($this->pad().substr($owner, 0, 32).pack('V', $permission).$id, true);
        for ($i = 0; $i < 50; $i++) {
            $hash = md5(substr($hash, 0, 16), true);
        }

        return substr($hash, 0, 16);
    }

    private function decryptStreams(string $binary, string $fileKey, int $encryptId): string
    {
        $offset = 0;
        $out = '';
        $length = strlen($binary);

        while (preg_match('/(\d+) (\d+) obj/', $binary, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $match[0][1];
            $out .= substr($binary, $offset, $start - $offset);
            $objectId = (int) $match[1][0];
            $generation = (int) $match[2][0];
            $end = strpos($binary, 'endobj', $start);
            $streamAt = strpos($binary, 'stream', $start);

            if ($end === false) {
                break;
            }

            if ($objectId === $encryptId || $streamAt === false || $streamAt > $end || ! preg_match('/\/Length\s+(\d+)/', substr($binary, $start, $streamAt - $start), $lenMatch)) {
                $out .= substr($binary, $start, $end + 6 - $start);
                $offset = $end + 6;

                continue;
            }

            $dataStart = $streamAt + 6;
            if (($binary[$dataStart] ?? '') === "\r") {
                $dataStart++;
            }
            if (($binary[$dataStart] ?? '') === "\n") {
                $dataStart++;
            }

            $size = (int) $lenMatch[1];
            $plain = $this->rc4($this->objectKey($fileKey, $objectId, $generation), substr($binary, $dataStart, $size));
            $out .= substr($binary, $start, $dataStart - $start).$plain;
            $offset = $dataStart + $size;
        }

        $out .= substr($binary, $offset);

        return str_replace('/Encrypt '.$encryptId.' 0 R', '', $out);
    }

    private function objectKey(string $fileKey, int $id, int $generation): string
    {
        $extra = substr(pack('V', $id), 0, 3).substr(pack('v', $generation), 0, 2);

        return substr(md5($fileKey.$extra, true), 0, 16);
    }

    private function pad(): string
    {
        return hex2bin('28BF4E5E4E758A4164004E56FFFA01082E2E00B6D0683E802F0CA9FE6453697A');
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function readLiteral(string $raw, int $start): array
    {
        $out = '';
        $depth = 1;
        $length = strlen($raw);

        for ($i = $start; $i < $length; $i++) {
            $char = $raw[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $out .= $char.$raw[++$i];

                continue;
            }
            if ($char === '(') {
                $depth++;
                $out .= $char;

                continue;
            }
            if ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return [$out, $i + 1];
                }
                $out .= $char;

                continue;
            }
            $out .= $char;
        }

        return [$out, $length];
    }

    private function pdfString(string $literal): string
    {
        $out = '';
        $length = strlen($literal);

        for ($i = 0; $i < $length; $i++) {
            if ($literal[$i] !== '\\' || $i + 1 >= $length) {
                $out .= $literal[$i];

                continue;
            }

            $next = $literal[++$i];
            if (ctype_digit($next)) {
                $octal = $next;
                for ($k = 0; $k < 2 && $i + 1 < $length && ctype_digit($literal[$i + 1]); $k++) {
                    $octal .= $literal[++$i];
                }
                $out .= chr(octdec($octal) & 255);

                continue;
            }

            $out .= match ($next) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b' => "\x08",
                'f' => "\f",
                default => $next,
            };
        }

        return $out;
    }

    private function rc4(string $key, string $data): string
    {
        $state = range(0, 255);
        $j = 0;
        $keyLength = strlen($key);

        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $state[$i] + ord($key[$i % $keyLength])) % 256;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
        }

        $i = 0;
        $j = 0;
        $out = '';
        $length = strlen($data);

        for ($n = 0; $n < $length; $n++) {
            $i = ($i + 1) % 256;
            $j = ($j + $state[$i]) % 256;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
            $out .= chr(ord($data[$n]) ^ $state[($state[$i] + $state[$j]) % 256]);
        }

        return $out;
    }
};
