<?php
/**
 * Страница списка новостей (/news/).
 */

get_header();
?>
<main class="container mx-auto max-w-7xl px-4 py-8">
    <h1 class="text-3xl md:text-4xl font-bold mb-6">Новости и статьи</h1>
    <?php if (have_posts()) : ?>
        <div class="grid gap-6 md:grid-cols-3">
            <?php while (have_posts()) : the_post(); ?>
                <article class="flex flex-col overflow-hidden rounded-xl border bg-card shadow-xs">
                    <?php if (has_post_thumbnail()) : ?>
                        <a href="<?php the_permalink(); ?>" class="block h-48 overflow-hidden bg-muted">
                            <?php the_post_thumbnail('medium_large', ['class' => 'h-full w-full object-cover']); ?>
                        </a>
                    <?php endif; ?>
                    <div class="flex flex-1 flex-col p-5">
                        <time class="text-xs text-muted-foreground mb-2"><?php echo esc_html(get_the_date('d.m.Y')); ?></time>
                        <h2 class="text-lg font-bold mb-2">
                            <a href="<?php the_permalink(); ?>" class="hover:text-primary transition-colors"><?php the_title(); ?></a>
                        </h2>
                        <p class="text-sm text-muted-foreground line-clamp-3 mb-4"><?php echo esc_html(get_the_excerpt()); ?></p>
                        <a href="<?php the_permalink(); ?>" class="mt-auto text-sm font-semibold text-primary hover:underline">Читать далее →</a>
                    </div>
                </article>
            <?php endwhile; ?>
        </div>
        <div class="mt-10"><?php the_posts_pagination(['mid_size' => 2]); ?></div>
    <?php else : ?>
        <p class="text-muted-foreground">Новостей пока нет.</p>
    <?php endif; ?>
</main>
<?php
get_footer();
