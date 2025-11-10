<?php
declare(strict_types=1);

final class ChaveRegistro
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const POSITION_MAP = [0, 3, 5, 7, 9, 10, 12, 14, 16, 18, 19, 21, 22, 23, 24];
    private const SHIFT_MAP = [5, 11, 7, 19, 13, 3, 17, 23, 9, 2, 15, 6, 21, 4, 8];
    private const DATE_POSITIONS = [1, 2, 4, 6, 8, 11, 13, 25, 26];
    private const LEGACY_DATE_POSITIONS = [1, 2, 4, 6, 8, 11, 13];
    private const CHECK_POSITIONS = [15, 17, 20];
    private const DATE_CODE_LENGTH = 9;
    private const LEGACY_DATE_CODE_LENGTH = 7;
    private const META_FLAG_SHIFT = 14;
    private const META_MINUTES_SHIFT = 15;
    private const META_DAYS_MAX = (1 << 14) - 1;
    private const DATE_REFERENCE = '1970-01-01 00:00:00';
    private const LEGACY_BLOCK_LENGTH = 25;
    private const BASE_BLOCK_LENGTH = 27;
    private const LENGTH_SEGMENT_SIZE = 2;

    public function gerar(
        string $id,
        string $nomeSistema,
        string $dataRegistro,
        int $permanente,
        ?string $dataFim
    ): string {
        $id = strtoupper(trim($id));
        if (strlen($id) !== 15) {
            throw new \InvalidArgumentException('IDU precisa ter 15 caracteres.');
        }
        $alphabet = self::ALPHABET;
        for ($i = 0; $i < 15; $i++) {
            if (strpos($alphabet, $id[$i]) === false) {
                throw new \InvalidArgumentException('IDU contém caractere inválido.');
            }
        }

        $nomeNormalizado = $this->normalizeNomeSistema($nomeSistema);
        $baseSegment = $this->buildBaseSegment($id, $dataRegistro, $permanente, $dataFim);
        $nomeSegmentRaw = $this->encodeNomeSegment($nomeNormalizado);
        $nomeSegment = $this->obfuscateSegment($id, $nomeSegmentRaw, false);

        return $id . '-' . $baseSegment . $nomeSegment;
    }

    public function decodificar(string $chave): array
    {
        try {
            $chave = trim($chave);
            if ($chave === '') {
                throw new \InvalidArgumentException('Chave inválida.');
            }

            $partes = explode('-', $chave, 2);
            if (count($partes) !== 2) {
                throw new \InvalidArgumentException('Chave inválida.');
            }

            $idu = strtoupper(trim($partes[0]));
            $bloc = strtoupper(trim($partes[1]));

            if (strlen($idu) !== 15) {
                throw new \InvalidArgumentException('Chave inválida.');
            }

            $baseLength = $this->inferBaseLength(strlen($bloc));
            $baseSegment = substr($bloc, 0, $baseLength);

            $meta = $this->parseBaseSegment($idu, $baseSegment);
            if ($meta === null) {
                throw new \RuntimeException('Chave inválida.');
            }

            $nomeSegment = substr($bloc, $baseLength);
            $nomeSistema = null;
            if ($nomeSegment !== '') {
                $nomeSistema = $this->decodeNomeSegment($idu, $nomeSegment);
            }

            return [
                'idu' => $idu,
                'data_registro' => $meta['data_registro'],
                'data_fim' => $meta['data_fim'],
                'permanente' => $meta['permanente'],
                'nome_sistema' => $nomeSistema,
            ];
        } catch (\Throwable $exception) {
            return ['erro' => $exception->getMessage()];
        }
    }

    public function decodificarParaJson(string $chave): string
    {
        return json_encode(
            $this->decodificar($chave),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function buildBaseSegment(
        string $id,
        string $dataRegistro,
        int $permanente,
        ?string $dataFim
    ): string {
        $alphabet = self::ALPHABET;
        $alphabetLength = strlen($alphabet);

        $permanente = $permanente ? 1 : 0;
        $dataFim = $permanente ? null : $dataFim;

        $dateCode = $this->encodeDateCode($dataRegistro, $permanente, $dataFim);
        $encoded = array_fill(0, self::BASE_BLOCK_LENGTH, $alphabet[0]);

        for ($i = 0; $i < 15; $i++) {
            $char = $id[$i];
            $index = strpos($alphabet, $char);
            if ($index === false) {
                throw new \RuntimeException('ID apresenta caractere inválido.');
            }
            $shift = self::SHIFT_MAP[$i];
            $pos = self::POSITION_MAP[$i];
            $encoded[$pos] = $alphabet[($index + $shift) % $alphabetLength];
        }

        foreach (self::DATE_POSITIONS as $offset => $position) {
            $encoded[$position] = $dateCode[$offset];
        }

        $hash = hash('sha256', $id . $dateCode);
        $checksumSeed = $this->checksumVector($id, $dateCode);
        foreach (self::CHECK_POSITIONS as $idx => $position) {
            $segment = substr($hash, $idx * 2, 2);
            $value = hexdec($segment);
            $modifier = ($checksumSeed[$idx] + $value + $idx) % $alphabetLength;
            $encoded[$position] = $alphabet[$modifier];
        }

        return implode('', $encoded);
    }

    private function parseBaseSegment(string $iduEsperado, string $bloc): ?array
    {
        $blocLength = strlen($bloc);
        if ($blocLength !== self::BASE_BLOCK_LENGTH && $blocLength !== self::LEGACY_BLOCK_LENGTH) {
            return null;
        }

        $alphabet = self::ALPHABET;
        $alphabetLength = strlen($alphabet);
        $caracteres = str_split($bloc);
        $recuperado = '';

        for ($i = 0; $i < 15; $i++) {
            $pos = self::POSITION_MAP[$i];
            $encodedChar = $caracteres[$pos] ?? null;
            if ($encodedChar === null) {
                return null;
            }
            $encodedIndex = strpos($alphabet, $encodedChar);
            if ($encodedIndex === false) {
                return null;
            }
            $shift = self::SHIFT_MAP[$i];
            $originalIndex = ($encodedIndex - $shift) % $alphabetLength;
            if ($originalIndex < 0) {
                $originalIndex += $alphabetLength;
            }
            $recuperado .= $alphabet[$originalIndex];
        }

        if ($recuperado !== $iduEsperado) {
            return null;
        }

        $positions = $blocLength === self::BASE_BLOCK_LENGTH
            ? self::DATE_POSITIONS
            : self::LEGACY_DATE_POSITIONS;

        $dateCode = '';
        foreach ($positions as $position) {
            $char = $caracteres[$position] ?? null;
            if ($char === null || strpos($alphabet, $char) === false) {
                return null;
            }
            $dateCode .= $char;
        }

        $meta = $blocLength === self::BASE_BLOCK_LENGTH
            ? $this->decodeDateCode($dateCode)
            : $this->decodeLegacyDateCode($dateCode);
        if ($meta === null) {
            return null;
        }

        $hash = hash('sha256', $recuperado . $dateCode);
        $checksumSeed = $this->checksumVector($recuperado, $dateCode);
        foreach (self::CHECK_POSITIONS as $idx => $position) {
            $segment = substr($hash, $idx * 2, 2);
            $value = hexdec($segment);
            $modifier = ($checksumSeed[$idx] + $value + $idx) % $alphabetLength;
            $expectedChar = $alphabet[$modifier];
            if (($caracteres[$position] ?? null) !== $expectedChar) {
                return null;
            }
        }

        return [
            'data_registro' => $meta['data_registro'],
            'permanente' => $meta['permanente'],
            'data_fim' => $meta['data_fim'],
        ];
    }

    private function encodeDateCode(string $dataRegistro, int $permanente, ?string $dataFim): string
    {
        $timezoneLocal = new \DateTimeZone(date_default_timezone_get());
        $timezoneUtc = new \DateTimeZone('UTC');
        $referencia = new \DateTimeImmutable(self::DATE_REFERENCE, $timezoneUtc);
        $data = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dataRegistro, $timezoneLocal);
        if ($data === false) {
            throw new \InvalidArgumentException('Data de registro inválida para chave.');
        }
        $dataUtc = $data->setTimezone($timezoneUtc);
        $diferenca = $dataUtc->getTimestamp() - $referencia->getTimestamp();
        if ($diferenca < 0) {
            throw new \InvalidArgumentException('Data de registro anterior à referência permitida.');
        }
        $minutos = intdiv($diferenca, 60);

        $flag = $permanente ? 1 : 0;
        $diasOffset = 0;
        if (!$flag && $dataFim !== null) {
            $fim = \DateTimeImmutable::createFromFormat('Y-m-d', $dataFim, $timezoneLocal);
            if ($fim instanceof \DateTimeImmutable) {
                $inicioDia = $data->setTime(0, 0, 0);
                $fimDia = $fim->setTime(0, 0, 0);
                $diasOffset = (int) floor(($fimDia->getTimestamp() - $inicioDia->getTimestamp()) / 86400);
                if ($diasOffset < 0) {
                    $diasOffset = 0;
                }
                if ($diasOffset > self::META_DAYS_MAX) {
                    $diasOffset = self::META_DAYS_MAX;
                }
            }
        }

        $valor = ($minutos << self::META_MINUTES_SHIFT)
            | ($flag << self::META_FLAG_SHIFT)
            | $diasOffset;

        return $this->encodeNumberBase32($valor, self::DATE_CODE_LENGTH);
    }

    private function decodeDateCode(string $code): ?array
    {
        if (strlen($code) !== self::DATE_CODE_LENGTH) {
            return null;
        }
        try {
            $valor = $this->decodeNumberBase32($code);
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        $diasOffset = $valor & self::META_DAYS_MAX;
        $flag = ($valor >> self::META_FLAG_SHIFT) & 0x1;
        $minutos = $valor >> self::META_MINUTES_SHIFT;

        $timezoneUtc = new \DateTimeZone('UTC');
        $referencia = new \DateTimeImmutable(self::DATE_REFERENCE, $timezoneUtc);
        $timestamp = $referencia->getTimestamp() + ($minutos * 60);
        if ($timestamp < 0) {
            return null;
        }
        $dataUtc = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezoneUtc);
        $timezoneLocal = new \DateTimeZone(date_default_timezone_get());
        $dataLocal = $dataUtc->setTimezone($timezoneLocal);
        $dataRegistro = $dataLocal->format('Y-m-d H:i:s');

        $dataFim = null;
        if ($flag === 0) {
            $base = $dataLocal->setTime(0, 0, 0);
            try {
                $intervalo = new \DateInterval('P' . (string) $diasOffset . 'D');
                $dataFimCalculada = $base->add($intervalo);
                $dataFim = $dataFimCalculada->format('Y-m-d');
            } catch (\Throwable $throwable) {
                $dataFim = $base->format('Y-m-d');
            }
        }

        return [
            'data_registro' => $dataRegistro,
            'permanente' => $flag === 1 ? 1 : 0,
            'data_fim' => $flag === 1 ? null : $dataFim,
        ];
    }

    private function decodeLegacyDateCode(string $code): ?array
    {
        if (strlen($code) !== self::LEGACY_DATE_CODE_LENGTH) {
            return null;
        }
        try {
            $minutos = $this->decodeNumberBase32($code);
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        $timezoneUtc = new \DateTimeZone('UTC');
        $referencia = new \DateTimeImmutable(self::DATE_REFERENCE, $timezoneUtc);
        $timestamp = $referencia->getTimestamp() + ($minutos * 60);
        if ($timestamp < 0) {
            return null;
        }
        $dataUtc = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($timezoneUtc);
        $timezoneLocal = new \DateTimeZone(date_default_timezone_get());
        $dataLocal = $dataUtc->setTimezone($timezoneLocal);

        return [
            'data_registro' => $dataLocal->format('Y-m-d H:i:s'),
            'permanente' => 0,
            'data_fim' => null,
        ];
    }

    private function checksumVector(string $id, string $dateCode): array
    {
        $alphabet = self::ALPHABET;
        $length = strlen($alphabet);
        $sum = 0;
        $idLength = strlen($id);
        for ($i = 0; $i < $idLength; $i++) {
            $index = strpos($alphabet, $id[$i]);
            if ($index === false) {
                $index = $i % $length;
            }
            $sum += ($index + ($i * 3) + 7);
        }

        $dateLength = strlen($dateCode);
        for ($j = 0; $j < $dateLength; $j++) {
            $index = strpos($alphabet, $dateCode[$j]);
            if ($index === false) {
                $index = 0;
            }
            $sum += ($index + ($j * 5) + 11);
        }

        $base = $sum % $length;
        $valores = [];
        $totalChecks = count(self::CHECK_POSITIONS);
        for ($k = 0; $k < $totalChecks; $k++) {
            $valores[$k] = ($base + (($k + 1) * 9) + ($sum % ($k + 3))) % $length;
        }
        return $valores;
    }

    private function encodeNumberBase32(int $valor, int $tamanho): string
    {
        if ($valor < 0) {
            throw new \InvalidArgumentException('Valor negativo não suportado para codificação.');
        }
        $alphabet = self::ALPHABET;
        $base = strlen($alphabet);
        $capacidade = 1;
        for ($i = 0; $i < $tamanho; $i++) {
            $capacidade *= $base;
        }
        if ($valor >= $capacidade) {
            throw new \InvalidArgumentException('Valor excede a capacidade de codificação.');
        }

        $chars = array_fill(0, $tamanho, $alphabet[0]);
        for ($pos = $tamanho - 1; $pos >= 0; $pos--) {
            $chars[$pos] = $alphabet[$valor % $base];
            $valor = intdiv($valor, $base);
        }

        return implode('', $chars);
    }

    private function decodeNumberBase32(string $codigo): int
    {
        $alphabet = self::ALPHABET;
        $base = strlen($alphabet);
        $resultado = 0;
        $length = strlen($codigo);
        for ($i = 0; $i < $length; $i++) {
            $char = $codigo[$i];
            $index = strpos($alphabet, $char);
            if ($index === false) {
                throw new \InvalidArgumentException('Código inválido.');
            }
            $resultado = ($resultado * $base) + $index;
        }
        return $resultado;
    }

    private function encodeNomeSegment(string $nomeSistema): string
    {
        $nomeSistema = $this->normalizeNomeSistema($nomeSistema);
        $length = strlen($nomeSistema);
        $segment = $this->encodeLength($length);
        if ($length === 0) {
            return $segment;
        }

        $alphabet = self::ALPHABET;
        $chars = str_split($nomeSistema);
        foreach ($chars as $char) {
            $ord = ord($char);
            $high = intdiv($ord, 32);
            $low = $ord % 32;
            $segment .= $alphabet[$high] . $alphabet[$low];
        }

        return $segment;
    }

    private function decodeNomeSegment(string $idu, string $segmentoCodificado): ?string
    {
        $segmentoCodificado = strtoupper($segmentoCodificado);
        $raw = $this->obfuscateSegment($idu, $segmentoCodificado, true);
        if (strlen($raw) < self::LENGTH_SEGMENT_SIZE) {
            throw new \RuntimeException('Segmento do sistema inválido.');
        }

        $lengthPart = substr($raw, 0, self::LENGTH_SEGMENT_SIZE);
        $nomeLength = $this->decodeLength($lengthPart);

        $expectedLength = self::LENGTH_SEGMENT_SIZE + ($nomeLength * 2);
        if (strlen($raw) !== $expectedLength) {
            throw new \RuntimeException('Segmento do sistema inválido.');
        }

        if ($nomeLength === 0) {
            return '';
        }

        $alphabet = self::ALPHABET;
        $resultado = '';
        $encoded = substr($raw, self::LENGTH_SEGMENT_SIZE);
        for ($i = 0; $i < $nomeLength; $i++) {
            $pair = substr($encoded, $i * 2, 2);
            $high = strpos($alphabet, $pair[0]);
            $low = strpos($alphabet, $pair[1]);
            if ($high === false || $low === false) {
                throw new \RuntimeException('Segmento do sistema inválido.');
            }
            $valor = ($high * 32) + $low;
            $resultado .= chr($valor);
        }

        return $resultado;
    }

    private function encodeLength(int $length): string
    {
        if ($length < 0 || $length > 1023) {
            throw new \InvalidArgumentException('Comprimento inválido para o nome do sistema.');
        }
        $alphabet = self::ALPHABET;
        $high = intdiv($length, 32);
        $low = $length % 32;
        return $alphabet[$high] . $alphabet[$low];
    }

    private function decodeLength(string $chars): int
    {
        if (strlen($chars) !== self::LENGTH_SEGMENT_SIZE) {
            throw new \RuntimeException('Segmento do sistema inválido.');
        }
        $alphabet = self::ALPHABET;
        $high = strpos($alphabet, $chars[0]);
        $low = strpos($alphabet, $chars[1]);
        if ($high === false || $low === false) {
            throw new \RuntimeException('Segmento do sistema inválido.');
        }
        return ($high * 32) + $low;
    }

    private function obfuscateSegment(string $idu, string $segment, bool $reverse): string
    {
        $alphabet = self::ALPHABET;
        $alphabetLength = strlen($alphabet);
        $seed = $this->createSeed($idu);
        $seedLength = count($seed);
        $chars = str_split($segment);
        $resultado = '';

        foreach ($chars as $index => $char) {
            $pos = strpos($alphabet, $char);
            if ($pos === false) {
                throw new \RuntimeException('Segmento inválido.');
            }
            $shiftBase = $seed[$index % $seedLength];
            $shiftMirror = $seed[$seedLength - 1 - ($index % $seedLength)];
            $shift = ($shiftBase + $shiftMirror + $index) % $alphabetLength;
            if ($reverse) {
                $novoIndex = $pos - $shift;
                while ($novoIndex < 0) {
                    $novoIndex += $alphabetLength;
                }
            } else {
                $novoIndex = ($pos + $shift) % $alphabetLength;
            }
            $resultado .= $alphabet[$novoIndex];
        }

        return $resultado;
    }

    private function createSeed(string $idu): array
    {
        $hash = hash('sha512', $idu . 'ChaveRegistroOficial', true);
        $alphabetLength = strlen(self::ALPHABET);
        $seed = [];
        $hashLength = strlen($hash);
        for ($i = 0; $i < $hashLength; $i++) {
            $seed[] = (ord($hash[$i]) + $i) % $alphabetLength;
        }
        return $seed;
    }

    private function inferBaseLength(int $blocLength): int
    {
        if ($blocLength < self::LEGACY_BLOCK_LENGTH) {
            throw new \InvalidArgumentException('Chave inválida.');
        }
        if ($blocLength === self::LEGACY_BLOCK_LENGTH) {
            return self::LEGACY_BLOCK_LENGTH;
        }
        if ($blocLength < self::BASE_BLOCK_LENGTH) {
            throw new \InvalidArgumentException('Chave inválida.');
        }
        return self::BASE_BLOCK_LENGTH;
    }

    private function normalizeNomeSistema(string $nomeSistema): string
    {
        $nomeSistema = strtolower(trim($nomeSistema));
        $nomeSistema = str_replace(' ', '_', $nomeSistema);
        if ($nomeSistema === '') {
            throw new \InvalidArgumentException('Nome do sistema inválido para chave.');
        }
        if (!preg_match('/^[a-z0-9_-]+$/', $nomeSistema)) {
            throw new \InvalidArgumentException('Nome do sistema inválido para chave.');
        }
        return $nomeSistema;
    }
}
