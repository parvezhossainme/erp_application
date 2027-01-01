<?php

namespace App\Http\Resources;

use App\Services\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Cached role and permission names to use instead of loading relations.
     *
     * @var array{roles: array<int, string>, permissions: array<int, string>}|null
     */
    private ?array $access = null;

    /**
     * @param  array{roles: array<int, string>, permissions: array<int, string>}  $access
     */
    public static function withAccess(mixed $resource, array $access): self
    {
        $instance = new self($resource);
        $instance->access = $access;

        return $instance;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'image_url' => resolve(FileStorageService::class)->url($this->image),
            'roles' => $this->access !== null
                ? $this->access['roles']
                : $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'permissions' => $this->access !== null
                ? $this->access['permissions']
                : $this->whenLoaded('roles', fn () => $this->getAllPermissions()->pluck('name')),
            'created_by_name' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
