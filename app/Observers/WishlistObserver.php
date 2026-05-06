<?php

namespace App\Observers;

use App\Models\Wishlist;

class WishlistObserver
{
    public function created(Wishlist $wishlist): void
    {
        $wishlist->listing()->increment('wishlist_count');
    }

    public function deleted(Wishlist $wishlist): void
    {
        $wishlist->listing()->decrement('wishlist_count');
    }
}
