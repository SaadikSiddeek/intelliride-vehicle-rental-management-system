<?php

namespace App\Services;

use App\Http\Controllers\Api\FuelTypeController;
use App\Http\Controllers\Api\VehicleCategoryController;
use App\Http\Controllers\Api\VehicleFeaturesController;
use App\Http\Controllers\Api\VehicleTransmissionController;
use App\Models\User;
use Illuminate\Http\Request;

/** Explicit adapters for regular application forms. New adapters share the same draft and confirmation flow. */
class AgentActionRegistry
{
    private const DEFINITIONS = [
        'create_fuel_type'=>['Fuel type','fuel_types.create','fuel_type_name',FuelTypeController::class,'saveFuelType',['fuel type','fuel option']],
        'create_transmission'=>['Transmission type','transmissions.create','transmission_name',VehicleTransmissionController::class,'saveVehicleTransmission',['transmission type','transmission option','transmission','gearbox type','gearbox option']],
        'create_vehicle_feature'=>['Vehicle feature','vehicle_features.create','feature_name',VehicleFeaturesController::class,'saveVehicleFeature',['vehicle feature','fleet feature','equipment feature','feature']],
        'create_vehicle_category'=>['Vehicle category','categories.create','category_name',VehicleCategoryController::class,'saveVehicleCategory',['vehicle category','fleet category','vehicle classification','category']],
    ];

    public function has(string $id): bool
    {
        return isset(self::DEFINITIONS[$id]);
    }

    private function visible(User $user): array
    {
        $permissions = app(PermissionService::class);
        $grants = $permissions->enabled() ? $permissions->effective($user) : [];
        return array_filter(self::DEFINITIONS, fn ($definition) => in_array($definition[1], $grants, true));
    }

    public function describe(User $user): array
    {
        return array_map(fn ($definition) => [
            'operation'=>'create', 'entity'=>$definition[0], 'aliases'=>$definition[5],
            'permission'=>$definition[1], 'confirmation'=>true,
        ], $this->visible($user));
    }

    public function allows(User $user, string $id): bool
    {
        return $this->has($id) && isset($this->visible($user)[$id]);
    }

    public function title(string $id): string
    {
        return self::DEFINITIONS[$id][0];
    }

    public function nameKey(string $id): string
    {
        return self::DEFINITIONS[$id][2];
    }

    public function schema(string $id): array
    {
        return [
            'title'=>$this->title($id),
            'fields'=>[
                ['name'=>$this->nameKey($id),'label'=>$this->title($id).' name','type'=>'text','required'=>true,'maxLength'=>100],
                ['name'=>'description','label'=>'Description','type'=>'textarea','maxLength'=>500],
                ['name'=>'status','label'=>'Status','type'=>'select','required'=>true,
                    'options'=>[['value'=>'1','label'=>'Active'],['value'=>'0','label'=>'Inactive']]],
            ],
        ];
    }

    public function prefill(string $id, mixed $name, string $userMessage): array
    {
        $fields = ['status'=>'1'];
        if (is_string($name) && $name !== '' && mb_strlen($name) <= 100 && mb_stripos($userMessage, $name) !== false) {
            $fields[$this->nameKey($id)] = $name;
        }
        return $fields;
    }

    public function validate(string $id, Request $request): array
    {
        $this->authorize($id, $request);
        $fields = $request->only([$this->nameKey($id),'description','status']);
        $handler = app(self::DEFINITIONS[$id][3]);
        return $handler->registryValidator(app(AgentBusinessTools::class)->input($request, $fields))->validate();
    }

    public function save(string $id, Request $request)
    {
        $this->authorize($id, $request);
        $definition = self::DEFINITIONS[$id];
        return app($definition[3])->{$definition[4]}($request);
    }

    private function authorize(string $id, Request $request): void
    {
        abort_unless($this->allows($request->user(), $id), 403, 'That operation is unavailable to your account.');
    }
}
