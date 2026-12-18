<?php
/**
 * Types d'action de synchronisation.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Ce qu'il faut faire pour un fichier.
 */
enum SyncActionType: string {
	case Create = 'create';
	case Update = 'update';
	case Trash  = 'trash';
}
