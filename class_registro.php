<?php
declare(strict_types=1);

require_once __DIR__ . '/class_chave_registro.php';

final class RegistroService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private \PDO $pdo;
    private string $token;
    private ChaveRegistro $chaveRegistro;

    public function __construct(string $dbPath, string $token)
    {
        $this->token = $token;
        $this->pdo = new \PDO('sqlite:' . $dbPath);
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->chaveRegistro = new ChaveRegistro();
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
        if ($permanente) {
            $dataFim = null;
        }
        $ativo = isset($data['ativo']) ? (int) !empty($data['ativo']) : 1;
        $agora = date('Y-m-d H:i:s');
        $chaveFinal = $this->chaveRegistro->gerar($id, $nomeSistema, $dataRegistro, $permanente, $dataFim);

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
        $chaveFinal = $this->chaveRegistro->gerar($id, $nomeSistema, $dataRegistro, $permanente, $dataFim);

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
                'data_fim' => $registro['data_fim'] ?? null,
                'permanente' => isset($registro['permanente']) ? (int) $registro['permanente'] : null,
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

    public function buildChaveFinal(
        string $id,
        string $dataRegistro,
        int $permanente = 0,
        ?string $dataFim = null,
        ?string $nomeSistema = null
    ): string {
        $permanente = $permanente ? 1 : 0;
        $dataRegistroNormalizada = $this->normalizeDate($dataRegistro);
        $dataFimNormalizada = $permanente ? null : $this->normalizeOptionalDate($dataFim);

        if ($nomeSistema === null || $nomeSistema === '') {
            $registro = $this->getById($id);
            if ($registro === null || empty($registro['nome_sistema'])) {
                throw new \InvalidArgumentException('Informe o nome do sistema para gerar a chave.');
            }
            $nomeSistema = (string) $registro['nome_sistema'];
            if (!$permanente && $dataFimNormalizada === null && array_key_exists('data_fim', $registro)) {
                $dataFimNormalizada = $this->normalizeOptionalDate($registro['data_fim']);
            }
            if (isset($registro['permanente'])) {
                $permanente = (int) $registro['permanente'];
                if ($permanente) {
                    $dataFimNormalizada = null;
                }
            }
        }

        $nomeSistemaSanitizado = $this->sanitizeNomeSistema($nomeSistema);
        if ($nomeSistemaSanitizado === '') {
            throw new \InvalidArgumentException('Informe um nome técnico válido (somente letras, números, hífen e underline).');
        }

        return $this->chaveRegistro->gerar(
            $id,
            $nomeSistemaSanitizado,
            $dataRegistroNormalizada,
            $permanente,
            $dataFimNormalizada
        );
    }

    public function decodeChave(string $chave): ?string
    {
        $detalhes = $this->chaveRegistro->decodificar($chave);
        return isset($detalhes['erro']) ? null : ($detalhes['idu'] ?? null);
    }

    public function getIdFromChave(string $chave): ?string
    {
        return $this->decodeChave($chave);
    }

    public function getDataRegistroFromChave(string $chave): ?string
    {
        $detalhes = $this->getDetalhesFromChave($chave);
        return $detalhes['data_registro'] ?? null;
    }

    public function getDataFimFromChave(string $chave): ?string
    {
        $detalhes = $this->getDetalhesFromChave($chave);
        return $detalhes['data_fim'] ?? null;
    }

    public function getDetalhesFromChave(string $chave): ?array
    {
        $detalhes = $this->chaveRegistro->decodificar($chave);
        if (isset($detalhes['erro'])) {
            return null;
        }

        $resultado = [
            'id' => $detalhes['idu'] ?? null,
            'data_registro' => $detalhes['data_registro'] ?? null,
            'data_fim' => $detalhes['data_fim'] ?? null,
            'permanente' => isset($detalhes['permanente']) ? (int) $detalhes['permanente'] : null,
            'nome_sistema' => $detalhes['nome_sistema'] ?? null,
        ];

        if (!empty($resultado['id'])) {
            $registro = $this->getById($resultado['id']);
            if ($registro !== null) {
                if ($resultado['nome_sistema'] === null && isset($registro['nome_sistema'])) {
                    $resultado['nome_sistema'] = $registro['nome_sistema'];
                }
                if ($resultado['permanente'] === null && isset($registro['permanente'])) {
                    $resultado['permanente'] = (int) $registro['permanente'];
                }
                if ($resultado['data_fim'] === null && array_key_exists('data_fim', $registro)) {
                    $resultado['data_fim'] = $registro['data_fim'];
                }
                if ($resultado['data_registro'] === null && isset($registro['data_registro'])) {
                    $resultado['data_registro'] = $registro['data_registro'];
                }
            }
        }

        return $resultado['id'] !== null ? $resultado : null;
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
            'SELECT id, nome_sistema, data_registro, data_fim, permanente, chave_final FROM registros'
        );
        $registros = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        if ($registros !== []) {
            $update = $this->pdo->prepare('UPDATE registros SET chave_final = :chave WHERE id = :id');
            foreach ($registros as $registro) {
                $dataRegistro = $registro['data_registro'] ?: $agora;
                $permanente = isset($registro['permanente']) ? (int) $registro['permanente'] : 0;
                $dataFimBanco = $permanente ? null : ($registro['data_fim'] ?? null);
                $dataFimNormalizada = $permanente ? null : $this->normalizeOptionalDate($dataFimBanco);
                $nomeSistema = $this->sanitizeNomeSistema($registro['nome_sistema'] ?? 'default');
                $chave = $this->chaveRegistro->gerar(
                    $registro['id'],
                    $nomeSistema,
                    $this->normalizeDate($dataRegistro),
                    $permanente,
                    $dataFimNormalizada
                );
                if ($chave !== ($registro['chave_final'] ?? '')) {
                    $update->execute([
                        ':chave' => $chave,
                        ':id' => $registro['id'],
                    ]);
                }
            }
        }

        $stmt = $this->pdo->query(
            "SELECT id, nome_sistema, data_registro, data_fim, permanente FROM registros WHERE chave_final IS NULL OR chave_final = ''"
        );
        $pendentes = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        if ($pendentes !== []) {
            $update = $this->pdo->prepare('UPDATE registros SET chave_final = :chave WHERE id = :id');
            foreach ($pendentes as $registro) {
                $data = $registro['data_registro'] ?: $agora;
                $permanenteRegistro = isset($registro['permanente']) ? (int) $registro['permanente'] : 0;
                $nomeSistema = $this->sanitizeNomeSistema($registro['nome_sistema'] ?? 'default');
                $dataFimRegistro = $permanenteRegistro ? null : $this->normalizeOptionalDate($registro['data_fim'] ?? null);
                $chave = $this->chaveRegistro->gerar(
                    $registro['id'],
                    $nomeSistema,
                    $this->normalizeDate($data),
                    $permanenteRegistro,
                    $dataFimRegistro
                );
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
