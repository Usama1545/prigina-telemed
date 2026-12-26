<?php

namespace App\Models;

use App\Services\FirestoreService;
use Illuminate\Support\Facades\Auth;

abstract class BaseModel
{
    protected FirestoreService $firestore;
    protected string $collection;

    public function __construct()
    {
        $this->firestore = app(FirestoreService::class);
    }

    // -------------------------
    // CRUD METHODS
    // -------------------------

    public function create(array $data)
    {
        $this->authorize('create', $data);

        $id = $data['id'] ?? uniqid();

        $data['id'] = $id;

        $response = $this->firestore->createWithId($this->collection, $id, $data);

        return $this->mapDocument($response);
    }

    public function find(string $id)
    {
        $doc = $this->firestore->find($this->collection, $id);

        $this->authorize('view', $doc);

        return $this->mapDocument($doc);
    }

    public function first(array $filters = [])
    {
        $doc = $this->firestore->first($this->collection, $filters);

        $this->authorize('view', $doc);

        return $this->mapDocument($doc);
    }

    public function all(array $filters = [])
    {
        $documents = $this->firestore->get($this->collection);

        return collect($documents)
            ->map(fn($doc) => $this->mapDocument($doc))
            ->filter(fn($doc) => $this->authorize('view', $doc, false))
            ->values();
    }

    public function update(string $id, array $data)
    {
        $existing = $this->find($id);

        $this->authorize('update', $existing);

        $updated = $this->firestore->update($this->collection, $id, $data);

        return $this->mapDocument($updated);
    }

    public function delete(string $id)
    {
        $existing = $this->find($id);

        $this->authorize('delete', $existing);

        return $this->firestore->delete($this->collection, $id);
    }

    // -------------------------
    // MAPPING (Firestore → PHP)
    // -------------------------

    protected function mapDocument($doc)
    {
        if (!$doc) return null;

        // Already normalized by FirestoreService
        return $doc;
    }

    // -------------------------
    // AUTHORIZATION LAYER
    // -------------------------

    protected function authorize(string $action, array $data = null, bool $throw = true)
    {
        // On admin pages act as the admin (set by AdminAuthMiddleware), even
        // if this browser is also logged in to the site as someone else.
        $adminUid = request()->attributes->get('admin_uid');

        $user = $adminUid
            ? (object) ['id' => $adminUid, 'role' => 'admin']
            : (object) [
                'id' => session('auth_uid'),
                'role' => session('auth_role'),
            ];
        if (!$user && $action === 'view') {
            return true;
        }

        if (!$user) {
            if ($throw) abort(401, 'Unauthorized');
            return false;
        }

        $allowed = $this->checkAccess($user, $action, $data);

        if (!$allowed && $throw) {
            abort(403, 'Forbidden');
        }

        return $allowed;
    }

    /**
     * Override this in child models
     */
    protected function checkAccess($user, string $action, ?array $data): bool
    {
        return true;
    }

    public static function query()
    {
        return new \App\Services\FirestoreQuery(
            app(static::class)->collection
        );
    }
}