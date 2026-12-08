<?php

namespace ErnestDefoe\Teaser\Api;

use ErnestDefoe\Teaser\Formatter\TeaseContent;
use ErnestDefoe\Teaser\Gate;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The box's copy travels on the forum payload (Karl's design), so opening a
 * premium discussion costs no extra request, and Google's rendered view is
 * the guest's. Nothing here is secret: it is the box everyone outside sees.
 */
class ForumFields
{
    public function __construct(
        private readonly SettingsRepositoryInterface $settings,
        private readonly Gate $gate,
    ) {
    }

    /** @return list<Schema\Arr> */
    public function __invoke(): array
    {
        return [
            Schema\Arr::make('premiumTeaser')
                ->visible(fn () => $this->gate->active())
                ->get(fn () => $this->box()),
        ];
    }

    /** @return array<string, mixed> */
    private function box(): array
    {
        $text = function (string $key): string {
            $value = $this->settings->get('ernestdefoe-teaser.'.$key);

            return is_string($value) ? trim($value) : '';
        };
        $bullets = preg_split('/\R/', $text('bullets'));
        $bullets = $bullets === false ? [] : $bullets;

        return [
            'heading' => $text('heading'),
            'message' => $text('message'),
            'bullets' => array_values(array_filter(array_map('trim', $bullets), fn ($line) => $line !== '')),
            'lines' => TeaseContent::lines($this->settings->get('ernestdefoe-teaser.lines')),
            'guest' => $this->audience('guest', $text),
            'member' => $this->audience('member', $text),
        ];
    }

    /**
     * @param callable(string): string $text
     * @return array<string, string>
     */
    private function audience(string $who, callable $text): array
    {
        return [
            'heading' => $text($who.'_heading'),
            'message' => $text($who.'_message'),
            'text' => $text($who.'_button_text'),
            'url' => $text($who.'_button_url'),
            'text2' => $text($who.'_button2_text'),
            'url2' => $text($who.'_button2_url'),
        ];
    }
}
