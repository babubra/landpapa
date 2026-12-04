<?php
/**
 * Модальное окно «Подберите мне участок» (с Honeypot-защитой).
 */
?>
<div id="rkk-callback-modal" class="fixed inset-0 z-[9999] hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="rkk-cb-title">
    <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" data-close-callback></div>
    <div class="relative z-10 w-full max-w-md rounded-2xl border bg-card p-6 text-card-foreground shadow-2xl">
        <div class="flex items-start justify-between gap-4 mb-4">
            <div>
                <h2 id="rkk-cb-title" class="text-xl font-bold">Подберите мне участок</h2>
                <p class="text-sm text-muted-foreground mt-1">Оставьте контакты — специалист свяжется с вами и подберёт лучшие варианты.</p>
            </div>
            <button type="button" data-close-callback class="rounded-lg p-1 text-muted-foreground hover:bg-muted cursor-pointer" aria-label="Закрыть">&times;</button>
        </div>

        <form id="rkk-callback-form" class="space-y-4">
            <!-- Honeypot (невидимое поле для защиты от ботов) -->
            <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

            <div>
                <label class="block text-sm font-medium mb-1">Ваше имя</label>
                <input type="text" name="name" placeholder="Иван"
                       class="w-full rounded-lg border bg-background px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Телефон <span class="text-destructive">*</span></label>
                <input type="tel" name="phone" required placeholder="+7 (900) 123-45-67"
                       class="w-full rounded-lg border bg-background px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Пожелания к участку</label>
                <textarea name="comment" rows="3" placeholder="Район, площадь, бюджет, ИЖС или сельхоз..."
                          class="w-full rounded-lg border bg-background px-3.5 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary"></textarea>
            </div>
            <div id="rkk-callback-msg" class="hidden rounded-lg p-3 text-sm"></div>
            <button type="submit"
                    class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-semibold text-primary-foreground hover:opacity-90 transition cursor-pointer">
                Отправить заявку
            </button>
            <p class="text-xs text-muted-foreground text-center">Нажимая кнопку, вы соглашаетесь на обработку персональных данных.</p>
        </form>
    </div>
</div>
