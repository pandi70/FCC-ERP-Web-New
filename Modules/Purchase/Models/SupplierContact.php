<?php

namespace Modules\Purchase\Models;

use Illuminate\Database\Eloquent\Model;

/** VendorContactMaster */
class SupplierContact extends Model
{
    protected $table = 'pur_supplier_contacts';

    protected $guarded = ['id'];
}
