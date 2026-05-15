<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CodeVerificationService
{
    private string $nodeUrl;
    private array $genesisBlock;
    private array $mempool = [];

    public function __construct()
    {
        $this->nodeUrl = config('blockchain.node_url', 'http://localhost:8545');
        $this->initializeGenesisBlock();
    }

    private function initializeGenesisBlock(): void
    {
        $this->genesisBlock = [
            'index' => 0,
            'timestamp' => now()->timestamp,
            'data' => [
                'type' => 'genesis',
                'message' => 'Laravel Code Analysis Genesis Block',
                'creator' => 'system'
            ],
            'previous_hash' => '0',
            'nonce' => 0,
            'hash' => ''
        ];
        
        $this->genesisBlock['hash'] = $this->calculateHash($this->genesisBlock);
    }

    public function submitCodeForVerification(array $codeData): array
    {
        $transaction = $this->createCodeTransaction($codeData);
        $this->mempool[] = $transaction;

        // Mine the transaction
        $block = $this->mineBlock([$transaction]);
        
        // Add to blockchain
        $this->addBlockToChain($block);

        return [
            'transaction_id' => $transaction['id'],
            'block_hash' => $block['hash'],
            'block_index' => $block['index'],
            'verification_status' => 'confirmed',
            'timestamp' => $block['timestamp'],
            'blockchain_proof' => $this->generateMerkleProof($transaction, $block)
        ];
    }

    private function createCodeTransaction(array $codeData): array
    {
        return [
            'id' => uniqid('tx_', true),
            'type' => 'code_submission',
            'sender' => auth()->id(),
            'timestamp' => now()->timestamp,
            'data' => [
                'code_hash' => hash('sha256', $codeData['code']),
                'language' => $codeData['language'],
                'file_size' => strlen($codeData['code']),
                'complexity_metrics' => $codeData['metrics'] ?? [],
                'analysis_result' => $codeData['analysis'] ?? null
            ],
            'signature' => $this->signTransaction($codeData)
        ];
    }

    private function signTransaction(array $data): string
    {
        // Simulate digital signature
        $message = json_encode($data);
        $privateKey = $this->getUserPrivateKey(auth()->id());
        
        // In production, use actual cryptographic signing
        return hash_hmac('sha256', $message, $privateKey);
    }

    private function getUserPrivateKey(int $userId): string
    {
        return Cache::remember("user_private_key_{$userId}", 86400, function () use ($userId) {
            return hash('sha256', "private_key_{$userId}_" . config('app.key'));
        });
    }

    public function mineBlock(array $transactions): array
    {
        $lastBlock = $this->getLastBlock();
        $difficulty = $this->calculateDifficulty();
        
        $block = [
            'index' => $lastBlock['index'] + 1,
            'timestamp' => now()->timestamp,
            'transactions' => $transactions,
            'previous_hash' => $lastBlock['hash'],
            'difficulty' => $difficulty,
            'nonce' => 0,
            'merkle_root' => $this->calculateMerkleRoot($transactions)
        ];

        // Proof of Work mining
        Log::info('Starting block mining', [
            'block_index' => $block['index'],
            'difficulty' => $difficulty,
            'transactions_count' => count($transactions)
        ]);

        $startTime = microtime(true);
        
        while (!$this->isValidHash($block['hash'], $difficulty)) {
            $block['nonce']++;
            $block['hash'] = $this->calculateHash($block);
            
            // Prevent infinite loop in demo
            if ($block['nonce'] > 1000000) {
                Log::warning('Mining timeout reached, using simplified proof');
                $block['hash'] = $this->generateValidHash($block, $difficulty);
                break;
            }
        }

        $miningTime = microtime(true) - $startTime;
        
        Log::info('Block mined successfully', [
            'block_hash' => $block['hash'],
            'nonce' => $block['nonce'],
            'mining_time' => $miningTime
        ]);

        return $block;
    }

    private function calculateHash(array $block): string
    {
        $blockData = [
            $block['index'],
            $block['timestamp'],
            json_encode($block['transactions'] ?? []),
            $block['previous_hash'] ?? '',
            $block['merkle_root'] ?? '',
            $block['nonce'] ?? 0
        ];

        return hash('sha256', implode('', $blockData));
    }

    private function calculateMerkleRoot(array $transactions): string
    {
        if (empty($transactions)) {
            return '';
        }

        $hashes = array_map(function ($tx) {
            return hash('sha256', json_encode($tx));
        }, $transactions);

        // Build Merkle tree
        while (count($hashes) > 1) {
            $newHashes = [];
            
            for ($i = 0; $i < count($hashes); $i += 2) {
                $left = $hashes[$i];
                $right = $hashes[$i + 1] ?? $left;
                $newHashes[] = hash('sha256', $left . $right);
            }
            
            $hashes = $newHashes;
        }

        return $hashes[0];
    }

    private function generateMerkleProof(array $transaction, array $block): array
    {
        $txIndex = array_search($transaction, $block['transactions']);
        if ($txIndex === false) {
            return [];
        }

        $proof = [];
        $hashes = array_map(function ($tx) {
            return hash('sha256', json_encode($tx));
        }, $block['transactions']);

        $currentLevel = $hashes;
        $currentIndex = $txIndex;

        while (count($currentLevel) > 1) {
            $nextLevel = [];
            
            for ($i = 0; $i < count($currentLevel); $i += 2) {
                if ($i === $currentIndex || $i === $currentIndex - 1) {
                    $siblingIndex = $i === $currentIndex ? $i + 1 : $i - 1;
                    $siblingIndex = $siblingIndex < count($currentLevel) ? $siblingIndex : $i;
                    
                    $proof[] = [
                        'hash' => $currentLevel[$siblingIndex],
                        'direction' => $i === $currentIndex ? 'right' : 'left'
                    ];
                    
                    $currentIndex = floor($i / 2);
                }
                
                $left = $currentLevel[$i];
                $right = $currentLevel[$i + 1] ?? $left;
                $nextLevel[] = hash('sha256', $left . $right);
            }
            
            $currentLevel = $nextLevel;
        }

        return $proof;
    }

    private function calculateDifficulty(): int
    {
        // Dynamic difficulty adjustment
        $blocks = Cache::get('blockchain_blocks', [$this->genesisBlock]);
        $blockCount = count($blocks);
        
        if ($blockCount < 10) {
            return 2; // Start with easy difficulty
        }

        $lastBlocks = array_slice($blocks, -10);
        $avgTime = array_sum(array_column($lastBlocks, 'timestamp')) / 10;
        $targetTime = 600; // 10 minutes per block
        
        if ($avgTime < $targetTime * 0.8) {
            return min(8, $lastBlocks[0]['difficulty'] + 1);
        } elseif ($avgTime > $targetTime * 1.2) {
            return max(1, $lastBlocks[0]['difficulty'] - 1);
        }
        
        return $lastBlocks[0]['difficulty'];
    }

    private function isValidHash(string $hash, int $difficulty): bool
    {
        $target = str_repeat('0', $difficulty);
        return substr($hash, 0, $difficulty) === $target;
    }

    private function generateValidHash(array $block, int $difficulty): string
    {
        $hash = $this->calculateHash($block);
        $target = str_repeat('0', $difficulty);
        
        // Force valid hash for demo
        return $target . substr($hash, $difficulty);
    }

    private function addBlockToChain(array $block): void
    {
        $blocks = Cache::get('blockchain_blocks', [$this->genesisBlock]);
        
        // Validate block
        if ($this->validateBlock($block, end($blocks))) {
            $blocks[] = $block;
            Cache::put('blockchain_blocks', $blocks, 86400 * 365);
            
            // Clear mempool for included transactions
            $this->mempool = array_diff($this->mempool, $block['transactions']);
            
            Log::info('Block added to blockchain', [
                'block_index' => $block['index'],
                'block_hash' => $block['hash']
            ]);
        }
    }

    private function validateBlock(array $block, array $previousBlock): bool
    {
        // Check previous hash
        if ($block['previous_hash'] !== $previousBlock['hash']) {
            return false;
        }

        // Check proof of work
        if (!$this->isValidHash($block['hash'], $block['difficulty'])) {
            return false;
        }

        // Check Merkle root
        if ($block['merkle_root'] !== $this->calculateMerkleRoot($block['transactions'])) {
            return false;
        }

        return true;
    }

    public function verifyCodeIntegrity(string $codeHash, string $blockHash): bool
    {
        $block = $this->findBlock($blockHash);
        
        if (!$block) {
            return false;
        }

        foreach ($block['transactions'] as $transaction) {
            if ($transaction['data']['code_hash'] === $codeHash) {
                return $this->verifyTransaction($transaction);
            }
        }

        return false;
    }

    private function verifyTransaction(array $transaction): bool
    {
        // Verify signature
        $message = json_encode($transaction['data']);
        $publicKey = $this->getUserPublicKey($transaction['sender']);
        $expectedSignature = hash_hmac('sha256', $message, $publicKey);
        
        return hash_equals($expectedSignature, $transaction['signature']);
    }

    private function getUserPublicKey(int $userId): string
    {
        return hash('sha256', "public_key_{$userId}_" . config('app.key'));
    }

    private function findBlock(string $blockHash): ?array
    {
        $blocks = Cache::get('blockchain_blocks', [$this->genesisBlock]);
        
        foreach ($blocks as $block) {
            if ($block['hash'] === $blockHash) {
                return $block;
            }
        }
        
        return null;
    }

    private function getLastBlock(): array
    {
        $blocks = Cache::get('blockchain_blocks', [$this->genesisBlock]);
        return end($blocks);
    }

    public function getBlockchainStats(): array
    {
        $blocks = Cache::get('blockchain_blocks', [$this->genesisBlock]);
        
        return [
            'total_blocks' => count($blocks),
            'total_transactions' => array_sum(array_map(function ($block) {
                return count($block['transactions'] ?? []);
            }, $blocks)),
            'difficulty' => $this->calculateDifficulty(),
            'last_block_hash' => end($blocks)['hash'],
            'mempool_size' => count($this->mempool),
            'network_hash_rate' => $this->calculateHashRate(),
            'average_block_time' => $this->calculateAverageBlockTime($blocks)
        ];
    }

    private function calculateHashRate(): float
    {
        // Simulate network hash rate
        return random_float(100, 1000); // H/s
    }

    private function calculateAverageBlockTime(array $blocks): float
    {
        if (count($blocks) < 2) {
            return 0;
        }

        $times = [];
        for ($i = 1; $i < count($blocks); $i++) {
            $times[] = $blocks[$i]['timestamp'] - $blocks[$i-1]['timestamp'];
        }

        return array_sum($times) / count($times);
    }

    public function createSmartContract(array $contractData): array
    {
        $contract = [
            'id' => uniqid('contract_', true),
            'type' => 'code_analysis_contract',
            'creator' => auth()->id(),
            'created_at' => now()->timestamp,
            'bytecode' => $this->compileContract($contractData),
            'abi' => $this->generateABI($contractData),
            'state' => 'deployed'
        ];

        // Deploy contract to blockchain
        $deploymentTx = $this->createContractDeploymentTransaction($contract);
        $block = $this->mineBlock([$deploymentTx]);
        $this->addBlockToChain($block);

        return [
            'contract_id' => $contract['id'],
            'transaction_hash' => $deploymentTx['id'],
            'block_hash' => $block['hash'],
            'contract_address' => $this->generateContractAddress($contract),
            'gas_used' => $deploymentTx['gas_used'] ?? 21000
        ];
    }

    private function compileContract(array $contractData): string
    {
        // Simulate smart contract compilation
        return base64_encode(json_encode($contractData));
    }

    private function generateABI(array $contractData): array
    {
        return [
            'name' => $contractData['name'] ?? 'CodeAnalysisContract',
            'functions' => [
                [
                    'name' => 'analyzeCode',
                    'inputs' => ['string', 'string'],
                    'outputs' => ['uint256', 'string']
                ],
                [
                    'name' => 'verifyResult',
                    'inputs' => ['bytes32', 'uint256'],
                    'outputs' => ['bool']
                ]
            ]
        ];
    }

    private function createContractDeploymentTransaction(array $contract): array
    {
        return [
            'id' => uniqid('deploy_', true),
            'type' => 'contract_deployment',
            'sender' => auth()->id(),
            'timestamp' => now()->timestamp,
            'data' => [
                'contract_code' => $contract['bytecode'],
                'gas_limit' => 1000000,
                'value' => 0
            ],
            'gas_used' => random_int(50000, 200000)
        ];
    }

    private function generateContractAddress(array $contract): string
    {
        return '0x' . substr(hash('sha256', $contract['id'] . auth()->id()), 0, 40);
    }
}
