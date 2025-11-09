<?php
declare(strict_types=1);

final class RegistroService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const POSITION_MAP = [0, 3, 5, 7, 9, 10, 12, 14, 16, 18, 19, 21, 22, 23, 24];
    private const SHIFT_MAP = [5, 11, 7, 19, 13, 3, 17, 23, 9, 2, 15, 6, 21, 4, 8];
    private const DATE_POSITIONS = [1, 2, 4, 6, 8, 11, 13];
    private const CHECK_POSITIONS = [15, 17, 20];
    private const DATE_CODE_LENGTH = 7;
    private const DATE_REFERENCE = '1970-01-01 00:00:00';

    private \PDO $pdo;
    private string $token;

    public function __construct(string $dbPath, string $token)
    {
        $this->token = $token;
        $this->pdo = new \PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->ensureSchema();
    }

    private function ensureSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS sistemas (
                nome_sistema TEXT PRIMARY KEY,
                nome_amigavel TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS registros (
                id TEXT PRIMARY KEY,
                nome_cliente TEXT,
                nome_sistema TEXT NOT NULL,
                email TEXT NOT NULL,
                telefone TEXT,
                numero_pedido TEXT,
                permanente INTEGER NOT NULL DEFAULT 0,
                data_registro TEXT NOT NULL,
                data_fim TEXT,
                ativo INTEGER NOT NULL DEFAULT 1,
                chave_final TEXT NOT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                FOREIGN KEY (nome_sistema) REFERENCES sistemas(nome_sistema) ON UPDATE CASCADE
            )'
        );

        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_registros_nome_sistema ON registros(nome_sistema)');
        $this->ensureLegacyColumns();
        $this->seedDefaultSistema();
        $this->backfillRegistroDefaults();
    }

    public function getSistemas(): array
    {
        $stmt = $this->pdo->query(
            'SELECT nome_sistema, nome_amigavel
             FROM sistemas
             ORDER BY nome_amigavel COLLATE NOCASE'
        );
        return $stmt->fetchAll(
            \PDO::FETCH_ASSOC
        ) ?: [];
    }

    public function addSistema(string $nomeSistema, string $nomeAmigavel): void
    {
        $nomeSistema = $this->sanitizeNomeSistema($nomeSistema);
        $nomeAmigavel = trim($nomeAmigavel);

        if ($nomeSistema === '') {
            throw new \InvalidArgumentException('Informe um nome técnico válido (somente letras, números, hífen e underline).');
        }
        if ($nomeAmigavel === '') {
            throw new \InvalidArgumentException('Informe um nome amigável.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO sistemas (nome_sistema, nome_amigavel, created_at)
             VALUES (:nome_sistema, :nome_amigavel, :created_at)'
        );

        try {
            $stmt->execute([
                ':nome_sistema' => $nomeSistema,
                ':nome_amigavel' => $nomeAmigavel,
                ':created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\PDOException $exception) {
            if ((int) $exception->getCode() === 23000) {
                throw new \InvalidArgumentException('Esse nome técnico já está cadastrado.');
            }
            throw $exception;
        }
    }

    public function deleteSistemas(array $nomes): int
    {
        $nomes = array_values(array_filter(array_map([$this, 'sanitizeNomeSistema'], $nomes)));
        $nomes = array_values(array_filter($nomes, static fn (string $nome): bool => $nome !== 'default'));
        if ($nomes === []) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($nomes), '?'));
        $stmt = $this->pdo->prepare('DELETE FROM sistemas WHERE nome_sistema IN (' . $placeholders . ')');
        try {
            $stmt->execute($nomes);
        } catch (\PDOException $exception) {
            if ((int) $exception->getCode() === 23000) {
                throw new \RuntimeException('Não é possível excluir sistemas vinculados a registros.');
            }
            throw $exception;
        }
        return $stmt->rowCount();
    }

    public function getSistema(string $nomeSistema): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sistemas WHERE nome_sistema = :nome');
        $stmt->bindValue(':nome', $this->sanitizeNomeSistema($nomeSistema), \PDO::PARAM_STR);
        $stmt->execute();
        $resultado = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $resultado !== false ? $resultado : null;
    }

    public function getAll(?string $term = null): array
    {
        if ($term !== null && $term !== '') {
            $like = '%' . $term . '%';
            $stmt = $this->pdo->prepare(
                'SELECT r.*, s.nome_amigavel
                 FROM registros r
                 LEFT JOIN sistemas s ON s.nome_sistema = r.nome_sistema
                 WHERE r.id LIKE :term
                    OR r.nome_cliente LIKE :term
                    OR r.nome_sistema LIKE :term
                    OR r.email LIKE :term
                    OR r.telefone LIKE :term
                    OR r.numero_pedido LIKE :term
                    OR s.nome_amigavel LIKE :term
                 ORDER BY r.data_registro DESC, r.created_at DESC'
            );
            $stmt->bindValue(':term', $like, \PDO::PARAM_STR);
            $stmt->execute();
            $registros = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            return array_map([$this, 'mapRegistroRow'], $registros);
        }

        $stmt = $this->pdo->query(
            'SELECT r.*, s.nome_amigavel
             FROM registros r
             LEFT JOIN sistemas s ON s.nome_sistema = r.nome_sistema
             ORDER BY r.data_registro DESC, r.created_at DESC'
        );
        $registros = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'mapRegistroRow'], $registros);
    }

    public function getById(string $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, s.nome_amigavel
             FROM registros r
             LEFT JOIN sistemas s ON s.nome_sistema = r.nome_sistema
             WHERE r.id = :id'
        );
        $stmt->bindValue(':id', $id, \PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return $this->mapRegistroRow($row);
    }

    public function create(array $data): array
    {
        $id = $this->generateUniqueId();
        $permanente = !empty($data['permanente']) ? 1 : 0;
        $nomeSistema = $this->sanitizeNomeSistema($data['nome_sistema'] ?? '');
        $this->requireSistemaExiste($nomeSistema);
        $dataRegistro = $this->normalizeDate($data['data_registro'] ?? null);
        $dataFim = $this->normalizeOptionalDate($data['data_fim'] ?? null);
        $ativo = isset($data['ativo']) ? (int) !empty($data['ativo']) : 1;
        $agora = date('Y-m-d H:i:s');
        $chaveFinal = $this->buildChaveFinal($id, $dataRegistro);
        if ($permanente) {
            $dataFim = null;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO registros (
                id, nome_cliente, nome_sistema, email, telefone, numero_pedido,
                permanente, data_registro, data_fim, ativo, chave_final, created_at, updated_at
            ) VALUES (
                :id, :nome_cliente, :nome_sistema, :email, :telefone, :numero_pedido,
                :permanente, :data_registro, :data_fim, :ativo, :chave_final, :created_at, :updated_at
            )'
        );

        $stmt->execute([
            ':id' => $id,
            ':nome_cliente' => $this->normalizeNullable($data['nome_cliente'] ?? null),
            ':nome_sistema' => $nomeSistema,
            ':email' => trim($data['email']),
            ':telefone' => $this->normalizeNullable($data['telefone'] ?? null),
            ':numero_pedido' => $this->normalizeNullable($data['numero_pedido'] ?? null),
            ':permanente' => $permanente,
            ':data_registro' => $dataRegistro,
            ':data_fim' => $dataFim,
            ':ativo' => $ativo,
            ':chave_final' => $chaveFinal,
            ':created_at' => $agora,
            ':updated_at' => $agora,
        ]);

        return $this->getById($id) ?? [];
    }

    public function update(string $id, array $data): bool
    {
        $registroAtual = $this->getById($id);
        if ($registroAtual === null) {
            return false;
        }
        $permanente = !empty($data['permanente']) ? 1 : 0;
        $agora = date('Y-m-d H:i:s');
        $nomeSistema = $this->sanitizeNomeSistema($data['nome_sistema'] ?? $registroAtual['nome_sistema'] ?? '');
        $this->requireSistemaExiste($nomeSistema);
        $dataRegistroInformada = $data['data_registro'] ?? null;
        if ($dataRegistroInformada === null || trim((string) $dataRegistroInformada) === '') {
            $dataRegistroInformada = $registroAtual['data_registro'] ?? null;
        }
        $dataRegistro = $this->normalizeDate($dataRegistroInformada);
        $dataFimInformada = $data['data_fim'] ?? ($registroAtual['data_fim'] ?? null);
        $dataFim = $this->normalizeOptionalDate($dataFimInformada);
        if ($permanente) {
            $dataFim = null;
        }
        $chaveFinal = $this->buildChaveFinal($id, $dataRegistro);

        $stmt = $this->pdo->prepare(
            'UPDATE registros SET
                nome_cliente = :nome_cliente,
                nome_sistema = :nome_sistema,
                email = :email,
                telefone = :telefone,
                numero_pedido = :numero_pedido,
                permanente = :permanente,
                data_registro = :data_registro,
                data_fim = :data_fim,
                ativo = :ativo,
                chave_final = :chave_final,
                updated_at = :updated_at
             WHERE id = :id'
        );

        return $stmt->execute([
            ':nome_cliente' => $this->normalizeNullable($data['nome_cliente'] ?? null),
            ':nome_sistema' => $nomeSistema,
            ':email' => trim($data['email']),
            ':telefone' => $this->normalizeNullable($data['telefone'] ?? null),
            ':numero_pedido' => $this->normalizeNullable($data['numero_pedido'] ?? null),
            ':permanente' => $permanente,
            ':data_registro' => $dataRegistro,
            ':data_fim' => $dataFim,
            ':ativo' => isset($data['ativo']) ? (int) !empty($data['ativo']) : 1,
            ':chave_final' => $chaveFinal,
            ':updated_at' => $agora,
            ':id' => $id,
        ]);
    }

    public function delete(array $ids): int
    {
        $ids = array_values(array_filter(array_map('trim', $ids)));
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare('DELETE FROM registros WHERE id IN (' . $placeholders . ')');
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public function registrar(string $token, array $dados): array
    {
        if ($token !== $this->token) {
            return ['erro' => 'Token inválido.'];
        }
        if (empty($dados['nome_sistema']) || empty($dados['email'])) {
            return ['erro' => 'Campos obrigatórios ausentes.'];
        }
        try {
            $registro = $this->create([
                'nome_cliente' => isset($dados['nome_cliente']) ? trim((string) $dados['nome_cliente']) : null,
                'nome_sistema' => trim((string) $dados['nome_sistema']),
                'email' => trim((string) $dados['email']),
                'telefone' => isset($dados['telefone']) ? trim((string) $dados['telefone']) : null,
                'numero_pedido' => isset($dados['numero_pedido']) ? trim((string) $dados['numero_pedido']) : null,
                'permanente' => !empty($dados['permanente']) ? 1 : 0,
                'ativo' => isset($dados['ativo']) ? (int) !empty($dados['ativo']) : 1,
                'data_registro' => isset($dados['data_registro']) ? trim((string) $dados['data_registro']) : null,
                'data_fim' => isset($dados['data_fim']) ? trim((string) $dados['data_fim']) : null,
            ]);
        } catch (\Throwable $exception) {
            return ['erro' => 'Falha ao registrar: ' . $exception->getMessage()];
        }
        return $registro !== []
            ? [
                'chave_final' => $registro['chave_final'],
                'id' => $registro['id'],
                'data_registro' => $registro['data_registro'] ?? null,
                'nome_sistema' => $registro['nome_sistema'] ?? null,
                'nome_amigavel' => $registro['nome_amigavel'] ?? null,
            ]
            : ['erro' => 'Falha ao registrar.'];
    }

    public function consultar(string $token, string $identificador): array
    {
        if ($token !== $this->token) {
            return ['erro' => 'Token inválido.'];
        }

        $identificador = trim($identificador);
        if ($identificador === '') {
            return ['erro' => 'Identificador obrigatório.'];
        }

        $idu = $identificador;
        if (str_contains($identificador, '-')) {
            $iduDecodificado = $this->getIdFromChave($identificador);
            if ($iduDecodificado === null) {
                return ['erro' => 'Chave inválida.'];
            }
            $idu = $iduDecodificado;
        }

        $registro = $this->getById($idu);
        if ($registro === null) {
            return ['erro' => 'Registro não encontrado.'];
        }
        return $registro;
    }

    public function buildChaveFinal(string $id, string $dataRegistro): string
    {
        if (strlen($id) !== 15) {
            throw new \InvalidArgumentException('ID precisa ter 15 caracteres.');
        }
        $alphabet = self::ALPHABET;
        $alphabetLength = strlen($alphabet);

        for ($i = 0; $i < 15; $i++) {
            if (strpos($alphabet, $id[$i]) === false) {
                throw new \RuntimeException('ID apresenta caractere inválido.');
            }
        }

        $dataRegistro = $this->normalizeDate($dataRegistro);
        $dateCode = $this->encodeDateCode($dataRegistro);

        $encoded = array_fill(0, 25, $alphabet[0]);

        for ($i = 0; $i < 15; $i++) {
            $char = $id[$i];
            $index = strpos($alphabet, $char);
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

        return $id . '-' . implode('', $encoded);
    }

    public function decodeChave(string $chave): ?string
    {
        $detalhes = $this->parseChave($chave);
        return $detalhes['id'] ?? null;
    }

    public function getIdFromChave(string $chave): ?string
    {
        return $this->decodeChave($chave);
    }

    public function getDataRegistroFromChave(string $chave): ?string
    {
        $detalhes = $this->parseChave($chave);
        return $detalhes['data_registro'] ?? null;
    }

    private function parseChave(string $chave): ?array
    {
        $partes = explode('-', $chave, 2);
        if (count($partes) !== 2) {
            return null;
        }
        [$iduInformado, $bloc] = $partes;
        if (strlen($iduInformado) !== 15 || strlen($bloc) !== 25) {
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

        if ($recuperado !== $iduInformado) {
            return null;
        }

        $dateCode = '';
        foreach (self::DATE_POSITIONS as $position) {
            $char = $caracteres[$position] ?? null;
            if ($char === null || strpos($alphabet, $char) === false) {
                return null;
            }
            $dateCode .= $char;
        }

        $dataRegistro = $this->decodeDateCode($dateCode);
        if ($dataRegistro === null) {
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
            'id' => $recuperado,
            'data_registro' => $dataRegistro,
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

    private function mapRegistroRow(array $row): array
    {
        if (isset($row['data_registro']) && $row['data_registro'] !== null) {
            $row['data_registro'] = $this->normalizeDate($row['data_registro']);
        }
        if (array_key_exists('data_fim', $row)) {
            $row['data_fim'] = $this->normalizeOptionalDate($row['data_fim']);
        }
        return $row;
    }

    private function sanitizeNomeSistema(?string $nome): string
    {
        $nome = strtolower(trim((string) $nome));
        $nome = str_replace(' ', '_', $nome);
        if ($nome !== '' && !preg_match('/^[a-z0-9_-]+$/', $nome)) {
            throw new \InvalidArgumentException('Nome técnico deve conter apenas letras, números, hífen e underline.');
        }
        return $nome;
    }

    private function requireSistemaExiste(string $nomeSistema): array
    {
        $sistema = $this->getSistema($nomeSistema);
        if ($sistema === null) {
            throw new \InvalidArgumentException('Sistema informado não está cadastrado.');
        }
        return $sistema;
    }

    private function normalizeNullable($valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim((string) $valor);
        return $texto === '' ? null : $texto;
    }

    private function normalizeDate(?string $valor): string
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());
        if ($valor === null || trim($valor) === '') {
            return (new \DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s');
        }
        $valor = trim($valor);
        $formatos = [
            'Y-m-d\TH:i:s',
            'Y-m-d\TH:i',
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'Y-m-d',
        ];
        foreach ($formatos as $formato) {
            $data = \DateTimeImmutable::createFromFormat($formato, $valor, $timezone);
            if ($data instanceof \DateTimeImmutable) {
                if ($formato === 'Y-m-d') {
                    $data = $data->setTime(0, 0, 0);
                }
                return $data->format('Y-m-d H:i:s');
            }
        }
        try {
            $data = new \DateTimeImmutable($valor, $timezone);
            return $data->format('Y-m-d H:i:s');
        } catch (\Exception $exception) {
            return (new \DateTimeImmutable('now', $timezone))->format('Y-m-d H:i:s');
        }
    }

    private function normalizeOptionalDate(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }
        $timezone = new \DateTimeZone(date_default_timezone_get());
        $formatos = ['Y-m-d', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i'];
        foreach ($formatos as $formato) {
            $data = \DateTimeImmutable::createFromFormat($formato, $valor, $timezone);
            if ($data instanceof \DateTimeImmutable) {
                return $data->format('Y-m-d');
            }
        }
        return null;
    }

    private function encodeDateCode(string $dataRegistro): string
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
        return $this->encodeNumberBase32($minutos, self::DATE_CODE_LENGTH);
    }

    private function decodeDateCode(string $code): ?string
    {
        if (strlen($code) !== self::DATE_CODE_LENGTH) {
            return null;
        }
        try {
            $minutos = $this->decodeNumberBase32($code);
        } catch (\InvalidArgumentException $exception) {
            return null;
        }

        $timezoneUtc = new \DateTimeZone('UTC');
        $referencia = new \DateTimeImmutable(self::DATE_REFERENCE, $timezoneUtc);
        try {
            $intervalo = \DateInterval::createFromDateString($minutos . ' minutes');
            if ($intervalo === false) {
                return null;
            }
            $dataUtc = $referencia->add($intervalo);
        } catch (\Throwable $throwable) {
            return null;
        }

        $timezoneLocal = new \DateTimeZone(date_default_timezone_get());
        return $dataUtc->setTimezone($timezoneLocal)->format('Y-m-d H:i:s');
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
                throw new \InvalidArgumentException('Caractere inválido na sequência codificada.');
            }
            $resultado = ($resultado * $base) + $index;
        }
        return $resultado;
    }

    private function ensureLegacyColumns(): void
    {
        $this->ensureColumn('sistemas', 'nome_amigavel', "TEXT NOT NULL DEFAULT ''");
        $this->ensureColumn('sistemas', 'created_at', 'TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP');

        $this->ensureColumn('registros', 'nome_sistema', "TEXT NOT NULL DEFAULT 'default'");
        $this->ensureColumn('registros', 'permanente', 'INTEGER NOT NULL DEFAULT 0');
        $this->ensureColumn('registros', 'data_registro', 'TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP');
        $this->ensureColumn('registros', 'data_fim', 'TEXT');
        $this->ensureColumn('registros', 'ativo', 'INTEGER NOT NULL DEFAULT 1');
        $this->ensureColumn('registros', 'chave_final', "TEXT NOT NULL DEFAULT ''");
        $this->ensureColumn('registros', 'created_at', 'TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP');
        $this->ensureColumn('registros', 'updated_at', 'TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    private function seedDefaultSistema(): void
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM sistemas WHERE nome_sistema = :nome');
        $stmt->execute([':nome' => 'default']);
        if ((int) $stmt->fetchColumn() === 0) {
            $insert = $this->pdo->prepare(
                'INSERT INTO sistemas (nome_sistema, nome_amigavel, created_at)
                 VALUES (:nome_sistema, :nome_amigavel, :created_at)'
            );
            $insert->execute([
                ':nome_sistema' => 'default',
                ':nome_amigavel' => 'Sistema Padrão',
                ':created_at' => date('Y-m-d H:i:s'),
            ]);
        } else {
            $update = $this->pdo->prepare(
                "UPDATE sistemas
                 SET nome_amigavel = :nome_amigavel
                 WHERE nome_sistema = :nome_sistema
                   AND (nome_amigavel IS NULL OR nome_amigavel = '')"
            );
            $update->execute([
                ':nome_sistema' => 'default',
                ':nome_amigavel' => 'Sistema Padrão',
            ]);
        }

        $this->pdo->exec(
            "UPDATE sistemas SET nome_amigavel = nome_sistema WHERE nome_amigavel IS NULL OR nome_amigavel = ''"
        );
    }

    private function backfillRegistroDefaults(): void
    {
        $agora = date('Y-m-d H:i:s');
        $this->pdo->exec(
            "UPDATE registros SET nome_sistema = 'default' WHERE nome_sistema IS NULL OR TRIM(nome_sistema) = ''"
        );

        $stmt = $this->pdo->prepare(
            "UPDATE registros SET data_registro = :agora WHERE data_registro IS NULL OR data_registro = ''"
        );
        $stmt->execute([':agora' => $agora]);

        $stmt = $this->pdo->prepare(
            "UPDATE registros SET created_at = :agora WHERE created_at IS NULL OR created_at = ''"
        );
        $stmt->execute([':agora' => $agora]);

        $stmt = $this->pdo->prepare(
            "UPDATE registros SET updated_at = :agora WHERE updated_at IS NULL OR updated_at = ''"
        );
        $stmt->execute([':agora' => $agora]);

        $this->pdo->exec('UPDATE registros SET permanente = 0 WHERE permanente IS NULL');
        $this->pdo->exec('UPDATE registros SET ativo = 1 WHERE ativo IS NULL');

        $stmt = $this->pdo->query(
            "SELECT id, data_registro FROM registros WHERE chave_final IS NULL OR chave_final = ''"
        );
        $pendentes = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        if ($pendentes !== []) {
            $update = $this->pdo->prepare('UPDATE registros SET chave_final = :chave WHERE id = :id');
            foreach ($pendentes as $registro) {
                $data = $registro['data_registro'] ?: $agora;
                $chave = $this->buildChaveFinal($registro['id'], $data);
                $update->execute([
                    ':chave' => $chave,
                    ':id' => $registro['id'],
                ]);
            }
        }
    }

    private function ensureColumn(string $table, string $column, string $definition): void
    {
        if (!$this->isValidIdentifier($table) || !$this->isValidIdentifier($column)) {
            throw new \InvalidArgumentException('Identificador inválido para ajuste de esquema.');
        }
        if ($this->columnExists($table, $column)) {
            return;
        }
        $sql = sprintf('ALTER TABLE %s ADD COLUMN %s %s', $table, $column, $definition);
        $this->pdo->exec($sql);
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->pdo->query("PRAGMA table_info('$table')");
        if (!$stmt) {
            return false;
        }
        while (($info = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
            if (($info['name'] ?? null) === $column) {
                return true;
            }
        }
        return false;
    }

    private function isValidIdentifier(string $identifier): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier) === 1;
    }

    private function generateUniqueId(): string
    {
        $alphabet = self::ALPHABET;
        $length = strlen($alphabet);
        do {
            $id = '';
            for ($i = 0; $i < 15; $i++) {
                $id .= $alphabet[random_int(0, $length - 1)];
            }
        } while ($this->idExists($id));

        return $id;
    }

    private function idExists(string $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM registros WHERE id = :id');
        $stmt->bindValue(':id', $id, \PDO::PARAM_STR);
        $stmt->execute();
        return (bool) $stmt->fetchColumn();
    }
}
