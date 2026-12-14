<?php

/*
| Media library: its page, the picker of the Image and Files fields, uploads.
*/

return [
    'title' => 'Médiathèque',
    'search_image' => 'Rechercher une image',
    'search_file' => 'Rechercher un fichier',
    'field' => [
        'choose_from_library' => 'Choisir dans la médiathèque',
        'image_missing' => 'Cette image n’existe plus dans la médiathèque.',
        'file_missing' => 'Ce fichier n’existe plus dans la médiathèque.',
        'files_count' => ':count / :max fichier|:count / :max fichiers',
    ],
    'picker' => [
        'no_results_for' => 'Aucun résultat pour « :search »',
        'empty' => 'La médiathèque est vide',
        'empty_image_hint' => 'Envoyez une première image ci-dessus.',
        'empty_file_hint' => 'Envoyez un premier fichier ci-dessus.',
    ],
    'upload' => [
        'drop_image' => 'Glissez une image ici ou',
        'drop_images' => 'Glissez des images ici ou',
        'drop_file' => 'Glissez un fichier ici ou',
        'drop_files' => 'Glissez des fichiers ici ou',
        'browse' => 'parcourez vos fichiers',
        'uploading' => 'Envoi en cours…',
        'image_formats' => 'JPG, PNG, WebP, GIF ou AVIF.',
        'file_formats' => 'Images, PDF, Word, Excel, PowerPoint, OpenDocument, texte ou ZIP.',
        'failed' => 'L’envoi a échoué.',
        'file_error' => ':file : :message',
    ],
    'library' => [
        'description' => 'Les images et documents de vos contenus, réutilisables partout.',
        'files_count' => ':count fichier|:count fichiers',
        'no_files_for' => 'Aucun fichier pour « :search »',
        'empty' => 'Pas encore de fichier',
        'empty_hint' => 'Glissez vos premières images ou vos premiers documents dans la zone ci-dessus.',
        'details' => 'Détails',
        'close_details' => 'Fermer les détails',
        'name' => 'Nom',
        'dimensions' => 'Dimensions',
        'size' => 'Poids',
        'added' => 'Ajout',
        'copy_url' => 'Copier l’adresse',
        'url_copied' => 'Adresse copiée',
        'used_in' => '{0} Dans aucun contenu|{1} Dans :count contenu|[2,*] Dans :count contenus',
        'in_trash' => 'À la corbeille',
        'delete_image' => 'Supprimer l’image',
        'delete_file' => 'Supprimer le fichier',
        'remove_before_deleting_image' => 'Retirez-la de ces contenus pour pouvoir la supprimer.',
        'remove_before_deleting_file' => 'Retirez-le de ces contenus pour pouvoir le supprimer.',
        'confirm_delete' => 'Supprimer définitivement « :name » ? Cette action est irréversible.',
        'deleted_image' => 'Image supprimée',
        'deleted_file' => 'Fichier supprimé',
        'delete_failed' => 'La suppression a échoué.',
    ],
];
