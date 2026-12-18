<?php
/**
 * Problème signalé dans un rapport : erreur ou avertissement.
 *
 * @package MarkdownGitPublisher
 */

namespace MarkdownGitPublisher\Core;

/**
 * Problème décrit par un code stable, ses valeurs et un message anglais.
 *
 * Le cœur ne traduit rien (décision 0009) : l'adaptateur WordPress choisit le
 * texte traduit d'après le code et les valeurs, et garde le message anglais
 * pour un code qu'il ne connaît pas.
 */
final class Problem {

	/**
	 * Crée le problème.
	 *
	 * @param string                              $code    Code stable, par exemple `status_unknown`.
	 * @param string                              $message Message en anglais, déjà complet.
	 * @param array<string, string|int|bool|null> $params  Valeurs utiles à la traduction.
	 */
	public function __construct(
		public readonly string $code,
		public readonly string $message,
		public readonly array $params = array(),
	) {
	}

	/**
	 * Valeurs du problème, pour l'enregistrer.
	 *
	 * @return array{code: string, message: string, params: array<string, string|int|bool|null>}
	 */
	public function to_array(): array {
		return array(
			'code'    => $this->code,
			'message' => $this->message,
			'params'  => $this->params,
		);
	}

	/**
	 * Recrée un problème enregistré par to_array(). Tolère des données abîmées.
	 *
	 * @param mixed $data Données enregistrées.
	 * @return self
	 */
	public static function from_array( mixed $data ): self {
		if ( ! is_array( $data ) ) {
			return new self( 'unknown', 'Unknown problem.' );
		}

		$params = array();
		if ( isset( $data['params'] ) && is_array( $data['params'] ) ) {
			foreach ( $data['params'] as $key => $value ) {
				if ( is_scalar( $value ) || null === $value ) {
					$params[ (string) $key ] = $value;
				}
			}
		}

		return new self(
			is_string( $data['code'] ?? null ) ? $data['code'] : 'unknown',
			is_string( $data['message'] ?? null ) ? $data['message'] : 'Unknown problem.',
			$params
		);
	}
}
