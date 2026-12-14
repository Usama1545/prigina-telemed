@include('errors.page', [
    'code' => 404,
    'title' => __('app.error_pages.title_404'),
    'message' => __('app.error_pages.message_404'),
])
