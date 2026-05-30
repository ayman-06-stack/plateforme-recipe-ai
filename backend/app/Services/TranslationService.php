<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class TranslationService
{
    protected $baseUrl = 'https://api.mymemory.translated.net';
    
    // Supported languages
    private $supportedLanguages = [
        'en' => 'English',
        'fr' => 'French', 
        'es' => 'Spanish', 
        'de' => 'German', 
        'it' => 'Italian'
    ];

    public function getSupportedLanguages(): array
    {
        return $this->supportedLanguages;
    }
    
    public function translateText(string $text, string $targetLang = 'fr'): ?string
    {
        // Validate target language
        if (!array_key_exists($targetLang, $this->supportedLanguages)) {
            return $text; // Return original text if language not supported
        }

        // Vérifier si la traduction est en cache
        $cacheKey = 'translation_' . md5($text . $targetLang);
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }
        
        try {
            $response = Http::retry(3, 500)
                ->get("{$this->baseUrl}/get", [
                    'q' => $text,
                    'langpair' => 'en|' . $targetLang,
                    'de' => 'your-email@example.com' // Optionnel mais recommandé
                ]);
            
            if ($response->successful()) {
                $translatedText = $response->json('responseData.translatedText');
                
                // Mettre en cache pour 30 jours
                Cache::put($cacheKey, $translatedText, now()->addDays(30));
                
                return $translatedText;
            }
            
            return $text; // Retourner le texte original en cas d'échec
        } catch (\Exception $e) {
            \Log::error('Erreur de traduction', ['message' => $e->getMessage()]);
            return $text; // Retourner le texte original en cas d'erreur
        }
    }
    
    public function translateArray(array $data, string $targetLang = 'fr'): array
    {
        // Ne traduire que si la langue cible est différente de l'anglais
        if ($targetLang === 'en') {
            return $data;
        }

        $translated = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $translated[$key] = $this->translateArray($value, $targetLang);
            } elseif (is_string($value)) {
                $translated[$key] = $this->translateText($value, $targetLang);
            } else {
                $translated[$key] = $value;
            }
        }
        return $translated;
    }
}