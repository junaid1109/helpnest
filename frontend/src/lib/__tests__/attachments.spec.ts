import { describe, expect, it } from 'vitest'

import { addFiles, formatBytes } from '@/lib/attachments'

function file(name: string, bytes = 100) {
  return new File(['x'.repeat(bytes)], name)
}

describe('attachment limits', () => {
  it('keeps files that fit', () => {
    const result = addFiles([], [file('a.png'), file('b.PDF')])

    expect(result.files.map((f) => f.name)).toEqual(['a.png', 'b.PDF'])
    expect(result.problems).toEqual([])
  })

  it('explains files it refuses', () => {
    const big = new File([new Uint8Array(11 * 1024 * 1024)], 'video.zip')

    const result = addFiles([], [file('run.exe'), big, file('ok.txt')])

    expect(result.files.map((f) => f.name)).toEqual(['ok.txt'])
    expect(result.problems).toEqual([
      'run.exe is a type of file that cannot be attached.',
      'video.zip is larger than 10.0 MB.',
    ])
  })

  it('stops at five files a message', () => {
    const current = ['1', '2', '3', '4'].map((n) => file(`${n}.txt`))

    const result = addFiles(current, [file('5.txt'), file('6.txt')])

    expect(result.files).toHaveLength(5)
    expect(result.problems).toEqual(['Only 5 files can go on one message.'])
  })

  it('formats sizes for people', () => {
    expect(formatBytes(512)).toBe('512 B')
    expect(formatBytes(2048)).toBe('2 KB')
    expect(formatBytes(3.5 * 1024 * 1024)).toBe('3.5 MB')
  })
})
