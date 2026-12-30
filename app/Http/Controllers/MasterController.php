<?php

namespace App\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use App\Exceptions\CustomException;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;


class MasterController extends Controller
{
    private const GENERIC_ERROR_MESSAGE = 'Terjadi kesalahan pada server.';

    public $data;
    public $messages;
    public $error;
    public $code;

    public function __construct()
    {
        $this->data = null;
        $this->messages = [];
        $this->error = false;
        $this->code = 200;
    }

    /**
    *Calls a given function and handles exceptions and transactions.
    *@param callable $func The function to call.
    *@param string|null $view The view to render if the request is made from a web page.
    *@param string|null $redirect The URL to redirect to if the request is a redirection.
    *@return \Illuminate\Http\Response|\Illuminate\View\View|\Illuminate\Http\RedirectResponse The response object or the rendered view.
    */
    public function callFunction($func, $view = null, $redirect = null)
    {
        // Instance controller bisa dipakai ulang antar-request (route menyimpan instance),
        // jadi state hasil request sebelumnya harus dibersihkan.
        $this->data = null;
        $this->messages = [];
        $this->error = false;
        $this->code = 200;

        if ($func) {
            DB::beginTransaction();
            try {
                $func($this);
                if (!count($this->messages)) {
                    array_push($this->messages, "Success");
                }

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                report($e);
                $this->error = true;
                $this->code = 500;
                $debug = (bool) config('app.debug');

                if ($e instanceof ValidationException) {
                    $errors = $e->validator->errors()->getMessages();
                    foreach ($errors as $error) {
                        array_push($this->messages, $error[0]);
                    }
                    $this->code = $e->status;
                } elseif ($e instanceof QueryException) {
                    // Pesan SQL mentah hanya ditampilkan saat debug
                    array_push($this->messages, $debug ? $e->errorInfo[2] : self::GENERIC_ERROR_MESSAGE);
                } elseif ($e instanceof ModelNotFoundException) {
                    array_push($this->messages, $debug ? $e->getMessage() : 'Data tidak ditemukan.');
                    $this->code = 404;
                } elseif ($e instanceof AuthorizationException) {
                    array_push($this->messages, 'Anda tidak memiliki akses.');
                    $this->code = 403;
                } elseif ($e instanceof CustomException) {
                    array_push($this->messages, $e->getMessage());
                    $this->code = $e->getCode();
                } elseif ($e instanceof HttpExceptionInterface) {
                    array_push($this->messages, $e->getMessage() ?: self::GENERIC_ERROR_MESSAGE);
                    $this->code = $e->getStatusCode();
                } else {
                    array_push($this->messages, $debug ? $e->getMessage() : self::GENERIC_ERROR_MESSAGE);
                }

                // If the return type is a view or a redirect, rethrow the exception to show the Laravel debug page
                if ($view || $redirect) {
                    // env('APP_ENV') == 'local' ? throw $e : abort($this->code);
                    throw $e;
                }
            }
        }

        // If a view is passed, check if it is a view object
        if ($view instanceof \Illuminate\View\View) {
            // return view($view, [
            //     "data" => $this->data,
            //     "messages" => $this->messages,
            //     "error" => $this->error,
            //     "code" => $this->code
            // ]);
            // Add additional data (if needed) to the view object
            return $view->with([
                "data" => $this->data,
                "messages" => $this->messages,
                "error" => $this->error,
                "code" => $this->code
            ]);
        } elseif ($redirect) {
            return redirect()->route($redirect)->with([
                "data" => $this->data,
                "messages" => $this->messages,
                "error" => $this->error,
                "code" => $this->code
            ]);
        } else {
            return response([
                "data" => $this->data,
                "messages" => $this->messages,
                "error" => $this->error,
            ], $this->code);
        }
    }
}
