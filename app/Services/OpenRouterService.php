<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenRouterService
{
    private ?string $apiKey = null;
    private string $model;
    private string $baseUrl = 'https://openrouter.ai/api/v1';
    
    public function __construct()
    {
        $this->apiKey = config('services.openrouter.api_key') ?: env('OPENROUTER_API_KEY');
        $this->model = config('services.openrouter.model') ?: env('OPENROUTER_MODEL', 'google/gemini-3.1-flash-lite-preview');
        
        if (empty($this->apiKey)) {
            Log::warning('[OpenRouterService] OPENROUTER_API_KEY is not configured in .env or config');
        } else {
            Log::info('[OpenRouterService] Initialized', [
                'model' => $this->model,
                'key_preview' => substr($this->apiKey, 0, 15) . '...',
            ]);
        }
    }
    
    public function generateContent(string $prompt, bool $jsonMode = false): array
    {
        Log::info('[OpenRouterService] Generate content with text', ['json_mode' => $jsonMode]);
        
        $payload = [
            'model' => 'google/gemini-3.1-flash-lite-preview',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
            'temperature' => 0.7,
            'max_tokens' => 2048,
        ];
        
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        
        return $this->sendRequest($payload);
    }
    
    public function generateContentWithImage(string $prompt, string $base64Image, string $mimeType, bool $jsonMode = false): array
    {
        Log::info('[OpenRouterService] Generate content with image', [
            'mime_type' => $mimeType,
            'image_size' => strlen($base64Image),
            'json_mode' => $jsonMode,
        ]);
        
        $visionModel = 'google/gemini-3.1-flash-lite-preview';
        
        Log::info('[OpenRouterService] Using vision model', ['model' => $visionModel]);
        
        $payload = [
            'model' => $visionModel,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => $prompt,
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => "data:{$mimeType};base64,{$base64Image}",
                            ],
                        ],
                    ],
                ],
            ],
            'temperature' => 0.5,
            'max_tokens' => 2048,
        ];
        
        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }
        
        return $this->sendRequest($payload, 90);
    }
    
    /**
     * Send request to OpenRouter API
     */
    private function sendRequest(array $payload, int $timeout = 60): array
    {
        if (empty($this->apiKey)) {
            throw new \Exception('OPENROUTER_API_KEY belum dikonfigurasi di file .env server.');
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type' => 'application/json',
                    'HTTP-Referer' => env('APP_URL', 'https://gizilens.com'),
                    'X-Title' => env('APP_NAME', 'Gizilens'),
                ])
                ->post($this->baseUrl . '/chat/completions', $payload);
            
            Log::info('[OpenRouterService] Response received', [
                'status' => $response->status(),
            ]);
            
            if ($response->successful()) {
                $data = $response->json();
                
                // Check if response contains error even with 200 status
                if (isset($data['error'])) {
                    Log::error('[OpenRouterService] API returned error', [
                        'error' => $data['error'],
                    ]);
                    throw new \Exception('OpenRouter API error: ' . ($data['error']['message'] ?? 'Unknown error'));
                }
                
                Log::info('[OpenRouterService] Raw response data', [
                    'data' => $data,
                ]);
                
                // Convert OpenRouter format to Gemini-like format for compatibility
                return [
                    'candidates' => [
                        [
                            'content' => [
                                'parts' => [
                                    [
                                        'text' => $data['choices'][0]['message']['content'] ?? '',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];
            }
            
            // Handle errors
            Log::error('[OpenRouterService] Request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            
            throw new \Exception('OpenRouter API error: ' . $response->body());
            
        } catch (\Exception $e) {
            Log::error('[OpenRouterService] Exception', [
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
    
    public function generateEmbedding(string $text): array
    {
        Log::info('[OpenRouterService] Generating text embedding', [
            'text_length' => strlen($text),
        ]);
        
        // 1. Prioritaskan endpoint OpenRouter Embeddings (sesuai import dataset Pinecone)
        if (!empty($this->apiKey)) {
            try {
                $embeddingModel = env('OPENROUTER_EMBEDDING_MODEL', 'openai/text-embedding-3-small');
                $response = Http::timeout(30)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $this->apiKey,
                        'Content-Type' => 'application/json',
                    ])
                    ->post($this->baseUrl . '/embeddings', [
                        'model' => $embeddingModel,
                        'input' => $text,
                    ]);
                
                if ($response->successful()) {
                    $data = $response->json();
                    $vector = $data['data'][0]['embedding'] ?? null;
                    if (is_array($vector) && !empty($vector)) {
                        Log::info('[OpenRouterService] OpenRouter embedding generated successfully', [
                            'model' => $embeddingModel,
                            'dimension' => count($vector),
                        ]);
                        return [
                            'embedding' => [
                                'values' => $vector,
                            ],
                        ];
                    }
                } else {
                    Log::warning('[OpenRouterService] OpenRouter embedding failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (\Exception $e) {
                Log::warning('[OpenRouterService] OpenRouter embedding exception: ' . $e->getMessage());
            }
        }
        
        // 2. Fallback ke Gemini jika GEMINI_API_KEY tersedia
        $geminiKey = env('GEMINI_API_KEY');
        if (!empty($geminiKey)) {
            try {
                $response = Http::timeout(30)
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                    ])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent?key={$geminiKey}", [
                        'model' => 'models/gemini-embedding-001',
                        'content' => [
                            'parts' => [
                                ['text' => $text]
                            ]
                        ]
                    ]);
                
                if ($response->successful()) {
                    $data = $response->json();
                    if (isset($data['embedding']['values'])) {
                        return [
                            'embedding' => [
                                'values' => $data['embedding']['values'],
                            ],
                        ];
                    }
                }
            } catch (\Exception $e) {
                Log::error('[OpenRouterService] Gemini embedding exception: ' . $e->getMessage());
            }
        }
        
        // 3. Fallback deterministic pseudo-embedding (dimensi 1536)
        Log::warning('[OpenRouterService] Using 1536-dim fallback embedding');
        return [
            'embedding' => [
                'values' => $this->generateFallbackEmbedding($text, 1536),
            ],
        ];
    }
    
    private function generateFallbackEmbedding(string $text, int $dimension = 1536): array
    {
        $embedding = [];
        $hash = md5($text);
        for ($i = 0; $i < $dimension; $i++) {
            $seed = hexdec(substr($hash, $i % 32, 2)) + $i;
            $embedding[] = (sin($seed) + cos($seed * 0.5)) / 2;
        }
        
        $norm = sqrt(array_sum(array_map(fn($x) => $x * $x, $embedding))) ?: 1.0;
        return array_map(fn($x) => $x / $norm, $embedding);
    }
    
    public function chat(string $systemPrompt, string $userMessage, float $temperature = 0.6, int $maxTokens = 800): string
    {
        Log::info('[OpenRouterService] Chat request', [
            'model' => $this->model,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ]);
        
        $payload = [
            'model' => 'google/gemini-3.1-flash-lite-preview',
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $systemPrompt,
                ],
                [
                    'role' => 'user',
                    'content' => $userMessage,
                ],
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];
        
        $response = $this->sendRequest($payload, 60);
        
        return $response['candidates'][0]['content']['parts'][0]['text'] ?? 'Maaf, saya tidak dapat memberikan respons saat ini.';
    }
    
    public function isAvailable(): bool
    {
        return !empty($this->apiKey);
    }
}
