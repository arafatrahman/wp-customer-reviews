<?php
if (!defined('ABSPATH')) {
    exit;
}

class Review_View {
    
    public function display_reviews($reviews, $counts, $current_status) {

        foreach ($reviews as &$review) {
            $post_type = get_post_type($review->positionid);
            $review->review_type = $post_type ? $post_type : 'unknown';
        }

        // Pagination and filtering
        $per_page = get_user_meta(get_current_user_id(), 'ctrw_reviews_per_page', true);
        $per_page = $per_page ? (int)$per_page : 10;
        $page = isset($_POST['paged']) ? max(1, intval($_POST['paged'])) : 1;
        $offset = ($page - 1) * $per_page;

        $selected_review_type = isset($_POST['review_type']) ? sanitize_text_field($_POST['review_type']) : '';

        if ($selected_review_type) {
            $reviews = array_filter($reviews, function($review) use ($selected_review_type) {
                return isset($review->review_type) && $review->review_type === $selected_review_type;
            });
        }

        $total_reviews = count($reviews);
        $all_reviews = array_slice($reviews, $offset, $per_page);
        $total_pages = ceil($total_reviews / $per_page);

        $statuses = [
            'all' => __('All', 'ctrw-reviews'),
            'approved' => __('Approved', 'ctrw-reviews'),
            'reject' => __('Reject', 'ctrw-reviews'),
            'pending' => __('Pending', 'ctrw-reviews'),
            'trash' => __('Trash', 'ctrw-reviews')
        ];
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Customer Reviews', 'ctrw-reviews'); ?></h1>
            <button type="button" class="button edit-review" data-update-type="add"><?php esc_html_e('Add Customer Reviews', 'ctrw-reviews'); ?></button>
            <button type="button" class="button import-review" id="import-customer-reviews"><?php esc_html_e('Import Customer Reviews', 'ctrw-reviews'); ?></button>
            <hr class="wp-header-end">

            <?php
            // Provide variables to the included template files
            include CTRW_PLUGIN_PATH . 'includes/views/admin/ctrw-datatable.php';
            include CTRW_PLUGIN_PATH . 'includes/views/admin/ctrw-reply-popup.php';
            include CTRW_PLUGIN_PATH . 'includes/views/admin/ctrw-review-update-popup.php';
            include CTRW_PLUGIN_PATH . 'includes/views/admin/ctrw-import-popup.php';
            ?>
        </div>
        <?php
    }
}