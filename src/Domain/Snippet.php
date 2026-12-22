<?php
/**
 * Draft isolation prototype. No runtime hooks or code execution.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace SnipTidy\Domain;

final class Snippet {
	private array $revisions = array();
	private ?int $active = null;

	public function save_draft( string $source ): int {
		$this->revisions[] = $source;
		return count( $this->revisions );
	}

	public function revision( int $id ): string {
		return $this->revisions[ $id - 1 ] ?? throw new \OutOfBoundsException( 'Unknown revision.' );
	}

	public function live_source(): ?string {
		return null === $this->active ? null : $this->revision( $this->active );
	}

	/** Only the application layer may provide the trusted validator. */
	public function publish( int $id, callable $validate ): void {
		$source = $this->revision( $id );
		if ( count( $this->revisions ) !== $id || true !== $validate( $source ) || count( $this->revisions ) !== $id ) {
			throw new \DomainException( 'Revision is stale or validation failed.' );
		}
		$this->active = $id;
	}

	public function pause(): void {
		$this->active = null;
	}

	public function restore_as_draft( int $id ): int {
		return $this->save_draft( $this->revision( $id ) );
	}
}
