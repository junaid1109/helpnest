/** Mirrors the server's limits so people hear about a problem before the upload starts. */
export const attachmentLimits = {
  maxFiles: 5,
  maxBytes: 10 * 1024 * 1024,
  extensions: [
    'jpg',
    'jpeg',
    'png',
    'gif',
    'webp',
    'pdf',
    'txt',
    'csv',
    'log',
    'doc',
    'docx',
    'xls',
    'xlsx',
    'ppt',
    'pptx',
    'zip',
  ],
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

/**
 * Adds files to a selection, keeping the ones that fit and explaining the ones that don't.
 */
export function addFiles(current: File[], incoming: File[]): { files: File[]; problems: string[] } {
  const files = [...current]
  const problems: string[] = []

  for (const file of incoming) {
    const extension = file.name.split('.').pop()?.toLowerCase() ?? ''

    if (!attachmentLimits.extensions.includes(extension)) {
      problems.push(`${file.name} is a type of file that cannot be attached.`)
    } else if (file.size > attachmentLimits.maxBytes) {
      problems.push(`${file.name} is larger than ${formatBytes(attachmentLimits.maxBytes)}.`)
    } else if (files.length >= attachmentLimits.maxFiles) {
      problems.push(`Only ${attachmentLimits.maxFiles} files can go on one message.`)
      break
    } else {
      files.push(file)
    }
  }

  return { files, problems }
}
