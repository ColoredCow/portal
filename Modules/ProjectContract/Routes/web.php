<?php

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::prefix('projectcontract')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/', 'ProjectContractController@index')->name('projectcontract.index');
        Route::get('/viewForm', 'ProjectContractController@viewForm')->name('projectcontract.view-form');
        Route::post('store', 'ProjectContractController@store')->name('projectcontract.store');
        Route::get('edit/{id}', 'ProjectContractController@edit')->name('projectcontract.edit');
        Route::post('update', 'ProjectContractController@update')->name('projectcontract.update');
        Route::get('delete/{id}', 'ProjectContractController@delete')->name('projectcontract.delete');
        Route::get('viewContract/{id}', 'ProjectContractController@viewContract')->name('projectcontract.view-contract');
        Route::post('send-review', 'ProjectContractController@sendReview')->name('projectcontract.send-review');
        Route::post('send-finance-review', 'ProjectContractController@sendFinanceReview')->name('projectcontract.send-finance-review');
        Route::get('internal-response/{id}', 'ProjectContractController@internalResponse')->name('projectcontract.internal-response');
    });

    // Clients have no account. They open these from the signed link in their email.
    Route::middleware('signed')->group(function () {
        Route::get('/review/{user}/{email}', 'ReviewController@index')->name('review');
        Route::get('client-response/{id}', 'ProjectContractController@clientResponse')->name('projectcontract.client-response');
        Route::post('client-update/{id}', 'ProjectContractController@clientUpdate')->name('projectcontract.client-update');
        Route::get('comment-history/{id}', 'ProjectContractController@commentHistory')->name('projectcontract.comment-history');
    });
});
