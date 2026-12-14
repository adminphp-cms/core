<?php

/*
| Media library: its page, the picker of the Image and Files fields, uploads.
*/

return [
    'title' => 'Media library',
    'search_image' => 'Search for an image',
    'search_file' => 'Search for a file',
    'field' => [
        'choose_from_library' => 'Choose from the media library',
        'image_missing' => 'This image no longer exists in the media library.',
        'file_missing' => 'This file no longer exists in the media library.',
        'files_count' => ':count / :max file|:count / :max files',
    ],
    'picker' => [
        'no_results_for' => 'No results for “:search”',
        'empty' => 'The media library is empty',
        'empty_image_hint' => 'Upload a first image above.',
        'empty_file_hint' => 'Upload a first file above.',
    ],
    'upload' => [
        'drop_image' => 'Drop an image here or',
        'drop_images' => 'Drop images here or',
        'drop_file' => 'Drop a file here or',
        'drop_files' => 'Drop files here or',
        'browse' => 'browse your files',
        'uploading' => 'Uploading…',
        'image_formats' => 'JPG, PNG, WebP, GIF or AVIF.',
        'file_formats' => 'Images, PDF, Word, Excel, PowerPoint, OpenDocument, text or ZIP.',
        'failed' => 'The upload failed.',
        'file_error' => ':file: :message',
    ],
    'library' => [
        'description' => 'The images and documents of your content, reusable anywhere.',
        'files_count' => ':count file|:count files',
        'no_files_for' => 'No files for “:search”',
        'empty' => 'No files yet',
        'empty_hint' => 'Drop your first images or documents in the area above.',
        'details' => 'Details',
        'close_details' => 'Close details',
        'name' => 'Name',
        'dimensions' => 'Dimensions',
        'size' => 'Size',
        'added' => 'Added',
        'copy_url' => 'Copy address',
        'url_copied' => 'Address copied',
        'used_in' => '{0} Not used in any content|{1} Used in :count content|[2,*] Used in :count contents',
        'in_trash' => 'In the trash',
        'delete_image' => 'Delete image',
        'delete_file' => 'Delete file',
        'remove_before_deleting_image' => 'Remove it from this content to be able to delete it.',
        'remove_before_deleting_file' => 'Remove it from this content to be able to delete it.',
        'confirm_delete' => 'Permanently delete “:name”? This cannot be undone.',
        'deleted_image' => 'Image deleted',
        'deleted_file' => 'File deleted',
        'delete_failed' => 'The deletion failed.',
    ],
];
