<?php
/**
 * Переиспользуемый мультиселект локаций (районы и посёлки с чекбоксами и живым поиском).
 *
 * @var array $args ['selected_ids' => int[], 'placeholder' => string, 'auto_submit' => bool]
 */

$selected_ids = array_values(array_unique(array_filter(array_map('intval', $args['selected_ids'] ?? []))));
$placeholder  = (string) ($args['placeholder'] ?? 'Вся Калининградская область');
$tree         = function_exists('rkk_get_location_tree') ? rkk_get_location_tree() : [];

// Собираем предвыбранные пункты с учётом иерархии «район → посёлки»
$selected_names = [];
$effective_ids  = [];
$group_states   = [];

foreach ($tree as $group) {
    $gid        = (int) $group['id'];
    $children   = $group['children'] ?? [];
    $child_ids  = array_map(static fn($c) => (int) $c['id'], $children);
    $parent_hit = in_array($gid, $selected_ids, true);

    $checked_child_ids = array_values(array_intersect($child_ids, $selected_ids));
    $all_children_hit  = !empty($child_ids) && count($checked_child_ids) === count($child_ids);
    $is_full_parent    = $parent_hit || $all_children_hit;

    $group_states[$gid] = [
        'parent_checked'       => $is_full_parent,
        'parent_indeterminate' => !$is_full_parent && !empty($checked_child_ids),
        'checked_children'     => $is_full_parent ? $child_ids : $checked_child_ids,
    ];

    if ($is_full_parent) {
        $effective_ids[]  = $gid;
        $selected_names[] = $group['name'];
    } else {
        foreach ($children as $child) {
            $cid = (int) $child['id'];
            if (in_array($cid, $checked_child_ids, true)) {
                $effective_ids[]  = $cid;
                $selected_names[] = $child['name'];
            }
        }
    }
}

$button_label = $placeholder;
if (count($selected_names) === 1 || count($selected_names) === 2) {
    $button_label = implode(', ', $selected_names);
} elseif (count($selected_names) > 2) {
    $button_label = 'Выбрано локаций: ' . count($selected_names);
}
?>
<div class="relative" data-location-picker data-placeholder="<?php echo esc_attr($placeholder); ?>">
    <input type="hidden" name="locations" value="<?php echo esc_attr(implode(',', $effective_ids)); ?>" data-lp-value>

    <button type="button" data-lp-toggle
            class="flex w-full items-center justify-between gap-2 rounded-lg border bg-background px-3 py-2 text-left text-sm hover:border-primary transition cursor-pointer">
        <span class="truncate <?php echo empty($effective_ids) ? 'text-muted-foreground' : 'font-medium text-foreground'; ?>" data-lp-label>
            <?php echo esc_html($button_label); ?>
        </span>
        <svg class="h-4 w-4 shrink-0 text-muted-foreground" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
    </button>

    <div data-lp-dropdown
         class="hidden absolute left-0 right-0 top-full z-50 mt-1.5 min-w-[290px] rounded-xl border bg-card text-card-foreground shadow-xl">
        <div class="p-2.5 border-b">
            <input type="text" data-lp-search placeholder="Поиск района или посёлка..."
                   class="w-full rounded-lg border bg-background px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
        </div>

        <div class="max-h-72 overflow-y-auto p-2 space-y-2" data-lp-list>
            <?php foreach ($tree as $group) :
                $gid   = (int) $group['id'];
                $state = $group_states[$gid];
                ?>
                <div class="space-y-1" data-lp-group data-group-id="<?php echo esc_attr((string) $gid); ?>" data-group-name="<?php echo esc_attr(mb_strtolower($group['name'])); ?>">
                    <label class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm font-semibold hover:bg-muted cursor-pointer"
                           data-lp-item data-item-name="<?php echo esc_attr(mb_strtolower($group['name'])); ?>">
                        <span class="flex items-center gap-2 min-w-0">
                            <input type="checkbox" class="h-4 w-4 rounded accent-primary cursor-pointer"
                                   data-lp-cb data-lp-parent-cb data-lp-name="<?php echo esc_attr($group['name']); ?>"
                                   value="<?php echo esc_attr((string) $gid); ?>"
                                   <?php checked($state['parent_checked']); ?>>
                            <span class="truncate"><?php echo esc_html($group['name']); ?></span>
                        </span>
                        <span class="text-xs font-normal text-muted-foreground shrink-0"><?php echo esc_html(number_format($group['count'], 0, ',', ' ')); ?></span>
                    </label>

                    <?php if (!empty($group['children'])) : ?>
                        <div class="pl-5 space-y-0.5">
                            <?php foreach ($group['children'] as $child) :
                                $cid = (int) $child['id'];
                                ?>
                                <label class="flex items-center justify-between gap-2 rounded-md px-2 py-1 text-sm hover:bg-muted cursor-pointer"
                                       data-lp-item data-item-name="<?php echo esc_attr(mb_strtolower($child['name'])); ?>">
                                    <span class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox" class="h-3.5 w-3.5 rounded accent-primary cursor-pointer"
                                               data-lp-cb data-lp-child-cb data-parent-id="<?php echo esc_attr((string) $gid); ?>" data-lp-name="<?php echo esc_attr($child['name']); ?>"
                                               value="<?php echo esc_attr((string) $cid); ?>"
                                               <?php checked(in_array($cid, $state['checked_children'], true)); ?>>
                                        <span class="truncate text-foreground/90"><?php echo esc_html($child['name']); ?></span>
                                    </span>
                                    <span class="text-xs text-muted-foreground shrink-0"><?php echo esc_html(number_format($child['count'], 0, ',', ' ')); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="flex items-center justify-between gap-2 border-t bg-muted/30 px-3 py-2 rounded-b-xl">
            <button type="button" data-lp-clear class="text-xs font-medium text-muted-foreground hover:text-foreground cursor-pointer">
                Сбросить
            </button>
            <button type="button" data-lp-done class="rounded-lg bg-primary px-3 py-1 text-xs font-semibold text-primary-foreground hover:opacity-90 cursor-pointer">
                Готово
            </button>
        </div>
    </div>
</div>
