<?php

namespace Notion\Webhooks\Data;

enum FileImportErrorType: string
{
    case ValidationError = "validation_error";
    case InternalSystemError = "internal_system_error";
    case DownloadError = "download_error";
    case UploadError = "upload_error";
}
