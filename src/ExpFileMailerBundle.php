<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 7x (se7enx.com). Part of se7enxweb/exp-file-mailer-bundle, licensed under the GNU GPL v2 or later.

namespace Se7enxweb\ExpFileMailerBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Keeps outgoing mail of dev and staging sites as .eml files: MAILER_DSN=file://default
 */
class ExpFileMailerBundle extends Bundle
{
}
