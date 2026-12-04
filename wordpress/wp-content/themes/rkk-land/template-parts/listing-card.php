<?php
/**
 * Карточка объявления (дизайн 1-в-1 с ListingCard.tsx).
 *
 * @var array $args ['card' => array]
 */

$card = $args['card'] ?? null;
if (!$card) {
    return;
}
$loc_label = $card['location']['full_label'] ?? 'Калининградская область';
?>
<article class="group flex flex-col overflow-hidden rounded-xl border bg-card text-card-foreground shadow-sm transition-shadow hover:shadow-lg">
    <a href="<?php echo esc_url($card['url']); ?>" class="relative block h-48 overflow-hidden bg-muted">
        <img src="<?php echo esc_url($card['image']); ?>"
             alt="<?php echo esc_attr($card['title']); ?>"
             width="640" height="420"
             loading="lazy" decoding="async"
             class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105">
        <?php if (!empty($card['plots_count']) && (int) $card['plots_count'] > 1) : ?>
            <span class="absolute top-3 left-3 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground shadow">
                <?php echo esc_html((string) $card['plots_count']); ?> уч.
            </span>
        <?php endif; ?>
        <?php if (!empty($card['land_use'])) : ?>
            <span class="absolute top-3 right-3 rounded-full bg-background/90 backdrop-blur px-2.5 py-1 text-xs font-semibold text-foreground shadow">
                <?php echo esc_html($card['land_use']); ?>
            </span>
        <?php endif; ?>
    </a>

    <div class="flex flex-1 flex-col p-4">
        <h3 class="mb-1.5 text-lg font-bold leading-snug line-clamp-2">
            <a href="<?php echo esc_url($card['url']); ?>" class="hover:text-primary transition-colors">
                <?php echo esc_html($card['title']); ?>
            </a>
        </h3>

        <div class="mb-3 flex items-center gap-1.5 text-sm text-muted-foreground">
            <svg class="h-4 w-4 shrink-0 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
            <span class="line-clamp-1"><?php echo esc_html($loc_label); ?></span>
        </div>

        <div class="mb-4 flex items-center gap-4 text-sm text-muted-foreground">
            <div class="flex items-center gap-1.5">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" x2="14" y1="3" y2="10"/><line x1="3" x2="10" y1="21" y2="14"/></svg>
                <span><?php echo esc_html($card['area_label']); ?></span>
            </div>
        </div>

        <div class="mt-auto flex items-end justify-between gap-2 border-t pt-3">
            <div>
                <div class="text-xl font-bold text-primary leading-tight">
                    <?php echo esc_html($card['price_label']); ?>
                </div>
                <?php if (!empty($card['price_per_sotka_label'])) : ?>
                    <div class="text-xs text-muted-foreground mt-0.5">
                        <?php echo esc_html($card['price_per_sotka_label']); ?>
                    </div>
                <?php endif; ?>
            </div>
            <a href="<?php echo esc_url($card['url']); ?>"
               class="inline-flex items-center justify-center rounded-lg bg-primary px-3.5 py-1.5 text-sm font-semibold text-primary-foreground hover:opacity-90 transition shrink-0">
                Подробнее
            </a>
        </div>
    </div>
</article>
