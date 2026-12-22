<?php

namespace Gaksash\Runtime\Lang;

use Gaksash\Runtime\ConfigCompiled;
use Psr\Http\Message\ServerRequestInterface;

final class RequestLangResolver
{
    public function __construct(
        private readonly ConfigCompiled $config,
        private readonly LangResolver $langResolver,
    ) {
    }

    public function resolve(ServerRequestInterface $request): ?string
    {
        $supported = $this->supportedLangs();
        $lang = strtolower(trim((string) ($request->getQueryParams()['lang'] ?? '')));

        if ($lang !== '' && in_array($lang, $supported, true)) {
            return $lang;
        }

        return $this->langResolver->fromHeader($request->getHeaderLine('Accept-Language'), $supported);
    }

    /**
     * @return non-empty-list<string>
     * @throws \RuntimeException wenn CONTENT_LANGS keine Sprache nennt
     */
    public function supportedLangs(): array
    {
        $raw = (string) $this->config->get('CONTENT_LANGS');
        $langs = array_values(array_filter(array_map('trim', explode(',', strtolower($raw)))));
        if ($langs === []) {
            throw new \RuntimeException(
                'Konfiguration ungültig: CONTENT_LANGS'
            );
        }
        return $langs;
    }
}
