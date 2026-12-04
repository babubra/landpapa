<?php
/**
 * Страница отдельной новости / статьи.
 */

get_header();
while (have_posts()) :
    the_post();
    ?>
    <main class="container mx-auto max-w-4xl px-4 py-8">
        <nav class="mb-4 text-sm text-muted-foreground">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="hover:text-primary">Главная</a> /
            <a href="<?php echo esc_url(home_url('/news/')); ?>" class="hover:text-primary">Новости</a>
        </nav>
        <article class="rounded-2xl border bg-card p-6 md:p-10 shadow-xs">
            <time class="text-xs text-muted-foreground"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
            <h1 class="mt-2 mb-6 text-3xl md:text-4xl font-bold"><?php the_title(); ?></h1>
            <?php if (has_post_thumbnail()) : ?>
                <div class="mb-6 overflow-hidden rounded-xl">
                    <?php the_post_thumbnail('large', ['class' => 'w-full h-auto']); ?>
                </div>
            <?php endif; ?>
            <div class="prose max-w-none dark:prose-invert leading-relaxed space-y-4">
                <?php the_content(); ?>
            </div>
        </article>
    </main>
<?php
endwhile;
get_footer();
