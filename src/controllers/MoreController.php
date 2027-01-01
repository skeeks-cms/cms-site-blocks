<?php
namespace skeeks\siteblocks\controllers;

use skeeks\siteblocks\more\MoreKey;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\SiteBlocks;
use yii\web\Controller;
use yii\web\Response;

/**
 * Следующая порция блока: {% part "more" %}. Единственное, что модуль открывает на сайте.
 *
 * Запрос только читает, поэтому CSRF-метка ему не нужна: чужая страница ответа не увидит. Из запроса берутся ключ, номера показанных записей и число порций;
 * отказ всегда одинаковый, причина — в журнале только у ошибок самого сайта.
 */
final class MoreController extends Controller
{
    public $enableCsrfValidation = false;
    public $layout = false;
    public $defaultAction = 'index';

    public function actionIndex(): Response
    {
        $response = \Yii::$app->response;
        $response->format = Response::FORMAT_JSON;
        foreach (['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'X-Accel-Expires' => '0', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff'] as $name => $value) {
            $response->headers->set($name, $value);
        }
        $request = \Yii::$app->request;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$request->isPost) {
            $response->headers->set('Allow', 'POST');

            return $this->answer(405);
        }
        try {
            $asked = self::asked($request->post('key'), $request->post('shown'), $request->post('portions', '1'));
            $key = $asked ? MoreKey::verify($asked[0], (int) \Yii::$app->skeeks->site->id) : null;
            $portion = $key ? \Yii::$app->get('siteBlocks')->portion($key, $asked[1], $asked[2]) : null;
        } catch (\Throwable $error) {
            \Yii::error('Порция блока не показана: '.$error, SiteBlocks::LOG);

            return $this->answer(503);
        }

        return $portion ? $this->answer(200, ['html' => $portion->html, 'count' => $portion->count, 'more' => $portion->isMore] + $portion->added) : $this->answer(410);
    }

    /** Всё проверяется до базы. @return array{0: string, 1: list<int>, 2: int}|null */
    private static function asked(mixed $key, mixed $shown, mixed $portions): ?array
    {
        if (!is_string($key) || !is_string($shown) || !is_string($portions) || strlen($key) > MoreKey::MAX_BYTES || strlen($shown) > SiteBlocks::MORE_SHOWN * 11
            || !Pcre::match('~^[1-9]\d{0,9}(,[1-9]\d{0,9})*$~D', $shown) || !Pcre::match('~^[1-9]\d{0,2}$~D', $portions)) {
            return null;
        }
        $ids = array_map('intval', explode(',', $shown));

        return count($ids) <= SiteBlocks::MORE_SHOWN && count($ids) === count(array_unique($ids)) ? [$key, $ids, (int) $portions] : null;
    }

    private function answer(int $status, array $data = []): Response
    {
        \Yii::$app->response->statusCode = $status;
        \Yii::$app->response->data = $data ?: new \stdClass;

        return \Yii::$app->response;
    }
}
