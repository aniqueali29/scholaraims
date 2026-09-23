<?php
declare(strict_types=1);

/**
 * Pure PHP Streaming DBF Reader for large FoxPro files
 */
class StreamingDbfReader {
    private $handle;
    private array $header;
    private array $fields = [];
    private string $filePath;

    public function __construct(string $filePath) {
        if (!file_exists($filePath)) {
            throw new InvalidArgumentException("DBF file not found: {$filePath}");
        }
        $this->filePath = $filePath;
        $this->handle = fopen($filePath, 'rb');
        if (!$this->handle) {
            throw new RuntimeException("Could not open DBF: {$filePath}");
        }
        $this->readHeader();
    }

    private function readHeader(): void {
        $raw = fread($this->handle, 32);
        if (strlen($raw) < 32) {
            throw new RuntimeException("Invalid DBF header length: {$this->filePath}");
        }
        $hdr = unpack('Cversion/Cy/Cm/Cd/VrecordCount/vheaderLength/vrecordLength', $raw);
        $this->header = $hdr;

        $offset = 32;
        while ($offset < $hdr['headerLength']) {
            $b = fread($this->handle, 1);
            if ($b === "\r" || $b === "\x0D" || $b === '' || feof($this->handle)) {
                break;
            }
            $fRaw = $b . fread($this->handle, 31);
            if (strlen($fRaw) < 32) break;
            $fieldName = strtoupper(rtrim(substr($fRaw, 0, 11), "\0 \x00"));
            $fieldType = substr($fRaw, 11, 1);
            $fieldLen = ord(substr($fRaw, 16, 1));
            $fieldDec = ord(substr($fRaw, 17, 1));
            $this->fields[] = [
                'name' => $fieldName,
                'type' => $fieldType,
                'len'  => $fieldLen,
                'dec'  => $fieldDec
            ];
            $offset += 32;
        }
        fseek($this->handle, $hdr['headerLength']);
    }

    public function getHeader(): array {
        return $this->header;
    }

    public function getFields(): array {
        return $this->fields;
    }

    public function readRecords(callable $callback, bool $includeDeleted = false, int $limit = 0): array {
        fseek($this->handle, $this->header['headerLength']);
        $recLen = $this->header['recordLength'];
        $totalRecs = $this->header['recordCount'];
        $processed = 0;
        $active = 0;
        $deleted = 0;

        while (!feof($this->handle) && $processed < $totalRecs) {
            $raw = fread($this->handle, $recLen);
            if (strlen($raw) < $recLen) break;
            $processed++;

            $isDeleted = (substr($raw, 0, 1) === '*');
            if ($isDeleted) {
                $deleted++;
                if (!$includeDeleted) continue;
            } else {
                $active++;
            }

            $pos = 1;
            $record = [];
            foreach ($this->fields as $f) {
                $record[$f['name']] = trim(substr($raw, $pos, $f['len']));
                $pos += $f['len'];
            }

            $callback($record, $processed, $isDeleted);

            if ($limit > 0 && $active >= $limit) {
                break;
            }
        }

        return [
            'total' => $processed,
            'active' => $active,
            'deleted' => $deleted
        ];
    }

    public function close(): void {
        if ($this->handle) {
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
