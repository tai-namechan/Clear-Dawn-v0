<?php

namespace App\Http\Controllers;

/**
 * すべての Controller の基底クラス。
 *
 * Controller は入出力（入力の受け取り・権限の確認・画面や JSON への受け渡し）だけを担当し、
 * 取得は Query、更新や業務処理は Service に任せる（CLAUDE.md の .cursor/rules/architecture-layers.mdc）。
 */
abstract class Controller
{
    //
}
