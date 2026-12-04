<?php
/**
 * Шаблон обычной страницы WordPress (например, «О компании»).
 */

get_header();
while (have_posts()) :
    the_post();
    ?>
    <main class="container mx-auto max-w-5xl px-4 py-8">
        <article class="rounded-2xl border bg-card p-6 md:p-10 shadow-xs">
            <h1 class="mb-6 text-3xl md:text-4xl font-bold"><?php the_title(); ?></h1>
            <div class="prose max-w-none dark:prose-invert leading-relaxed space-y-4">
                <?php the_content(); ?>
            </div>
        </article>
    </main>
<?php
endwhile;
get_footer();
