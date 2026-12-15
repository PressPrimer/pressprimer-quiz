/**
 * Question Stem Editor Component
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

import { useState, useRef, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Card, Typography, Tooltip, Space, Progress } from 'antd';
import { QuestionCircleOutlined } from '@ant-design/icons';
import ImageUploadModal from './ImageUploadModal';
import MathInsertModal from './MathInsertModal';
import { useEditorContext } from '../../editors/EditorContext';
import { getPpqContentStyle } from '../../utils/ppqTheme';
import { cleanPastedHtml, stylePluginImages } from '../../utils/cleanPastedHtml';

const { Title, Text } = Typography;

// Dashboard stem editors get their own IDs, so a page can hold more than one.
let stemCounter = 0;


const StemEditor = ({ value, onChange }) => {
	const { surface, site } = useEditorContext();
	const isDashboard = 'dashboard' === surface;
	// Math notation authoring is shown only when the site setting is on.
	const mathEnabled = site.mathEnabled;
	const [charCount, setCharCount] = useState(0);
	const [imageModalOpen, setImageModalOpen] = useState(false);
	const [mathModalOpen, setMathModalOpen] = useState(false);
	const editorRef = useRef(null);
	const editorInstanceRef = useRef(null);
	const textareaSyncRef = useRef(null);
	const maxChars = 10000;
	// wp-admin keeps its one fixed ID.
	const [editorId] = useState(() => (isDashboard ? `ppq-stem-editor-${++stemCounter}` : 'ppq-stem-editor'));
	const [isInitialized, setIsInitialized] = useState(false);
	const onChangeRef = useRef(onChange);

	// Always keep the ref updated with the latest onChange callback
	useEffect(() => {
		onChangeRef.current = onChange;
	}, [onChange]);

	// Initialize TinyMCE when component mounts
	useEffect(() => {
		let timeoutId;

		const initEditor = () => {
			if (isInitialized || !editorRef.current) return;

			if (window.wp && window.wp.editor) {
				try {
					// Remove any existing editor with this ID
					if (window.wp.editor.getDefaultSettings) {
						window.wp.editor.remove(editorId);
					}

					// Initialize editor
					window.wp.editor.initialize(editorId, {
						tinymce: {
							wpautop: true,
							// The dashboard uses TinyMCE's own link dialog: wplink
							// needs wp-admin's ajaxurl.
							plugins: isDashboard
								? 'lists,link,textcolor,paste,wordpress'
								: 'lists,link,textcolor,paste,wordpress,wplink',
							...(isDashboard ? { content_style: getPpqContentStyle(editorRef.current) } : {}),
							toolbar1: `formatselect,bold,italic,bullist,numlist,link,forecolor,ppq_image,${mathEnabled ? 'ppq_math,' : ''}removeformat`,
							height: 300,
							// Pasted text: the same clean-up in every browser (feature 5).
							// What the author copies inside an editor keeps its formatting.
							paste_webkit_styles: 'none',
							paste_retain_style_properties: '',
							paste_preprocess: (plugin, args) => {
								if (!args.internal) {
									args.content = cleanPastedHtml(args.content);
								}
							},
							paste_postprocess: (plugin, args) => {
								if (!args.internal) {
									stylePluginImages(args.node);
								}
							},
							setup: (editor) => {
								editor.addButton('ppq_image', {
									icon: 'image',
									tooltip: __('Insert image', 'pressprimer-quiz'),
									onclick: () => {
										setImageModalOpen(true);
									},
								});

								if (mathEnabled) {
									editor.addButton('ppq_math', {
										text: 'Σ',
										tooltip: __('Insert math', 'pressprimer-quiz'),
										onclick: () => {
											setMathModalOpen(true);
										},
									});
								}
							},
							init_instance_callback: (editor) => {
								editorInstanceRef.current = editor;
								setIsInitialized(true);

								// Track character count
								const updateCount = () => {
									const content = editor.getContent({ format: 'text' });
									setCharCount(content.length);
								};

								// Set initial content and update count
								if (value) {
									editor.setContent(value);
								}
								// Update count after content is set
								updateCount();

								editor.on('input change keyup', () => {
									updateCount();
									// Always call the latest onChange using the ref
									onChangeRef.current(editor.getContent());
								});
							},
						},
						quicktags: true,
						mediaButtons: false,
					});

					// Code (Text) view edits happen directly in the underlying
					// textarea, which TinyMCE's events never see — without this
					// listener, an edit made only in Code view is silently
					// DISCARDED on save (the form state still holds the Visual
					// editor's last content). Visual mode only writes to the
					// textarea programmatically (no input events), so this
					// never double-fires.
					if (editorRef.current && !textareaSyncRef.current) {
						const textareaNode = editorRef.current;
						const syncFromTextarea = (event) => {
							onChangeRef.current(event.target.value);
							setCharCount(
								event.target.value.replace(/<[^>]*>/g, '').length
							);
						};
						textareaSyncRef.current = {
							node: textareaNode,
							handler: syncFromTextarea,
						};
						// 'change' as well as 'input': quicktags toolbar
						// buttons insert programmatically (no input event),
						// and change fires on blur — which clicking Save
						// triggers — so button-only edits are captured too.
						textareaNode.addEventListener('input', syncFromTextarea);
						textareaNode.addEventListener('change', syncFromTextarea);
					}
				} catch (error) {
					// Editor initialization failed - will retry
				}
			} else {
				// Retry if wp.editor isn't ready yet
				timeoutId = setTimeout(initEditor, 100);
			}
		};

		// Small delay to ensure DOM is ready
		timeoutId = setTimeout(initEditor, 100);

		return () => {
			clearTimeout(timeoutId);
			if (textareaSyncRef.current) {
				textareaSyncRef.current.node.removeEventListener(
					'input',
					textareaSyncRef.current.handler
				);
				textareaSyncRef.current.node.removeEventListener(
					'change',
					textareaSyncRef.current.handler
				);
				textareaSyncRef.current = null;
			}
			if (editorInstanceRef.current) {
				try {
					window.wp.editor.remove(editorId);
				} catch (e) {
					// Ignore cleanup errors
				}
				editorInstanceRef.current = null;
			}
			setIsInitialized(false);
		};
	}, []);

	// Update editor content when value prop changes
	useEffect(() => {
		if (isInitialized && editorInstanceRef.current && value !== undefined) {
			// Never push into TinyMCE while the Code (Text) tab is active:
			// the user is editing the textarea directly, and a programmatic
			// setContent here echoes back through TinyMCE's change event,
			// re-normalizing (and autop-wrapping) the markup they just typed.
			// switchEditors performs the sync when they return to Visual.
			const wrap = document.getElementById(`wp-${editorId}-wrap`);
			if (wrap && wrap.classList.contains('html-active')) {
				return;
			}
			const currentContent = editorInstanceRef.current.getContent();
			// Only update if the content is different to avoid cursor jumps
			if (currentContent !== value) {
				editorInstanceRef.current.setContent(value || '');
			}
		}
	}, [value, isInitialized]);

	// Handle a successful image upload: insert the <img> at the editor caret.
	// The inline style centers the image horizontally so editor preview and
	// frontend rendering match. The data-ppq-attachment-id attribute lets
	// the refcount cleanup target the exact element on duplicate / delete
	// without URL parsing.
	const handleImageUpload = ({ id, url }) => {
		setImageModalOpen(false);

		const editor = editorInstanceRef.current;
		if (!editor) return;

		const html = `<img src="${url}" alt="" data-ppq-attachment-id="${id}" style="display: block; margin: 0 auto;" />`;
		editor.execCommand('mceInsertContent', false, html);
	};

	// Insert delimited LaTeX (\( ... \) or \[ ... \]) at the editor caret.
	const handleMathInsert = (delimited) => {
		setMathModalOpen(false);

		const editor = editorInstanceRef.current;
		if (!editor) return;

		editor.execCommand('mceInsertContent', false, delimited);
	};

	const percentUsed = (charCount / maxChars) * 100;
	const getStrokeColor = () => {
		if (percentUsed > 90) {
			return '#ff4d4f';
		}
		if (percentUsed > 75) {
			return '#faad14';
		}
		return '#52c41a';
	};
	const strokeColor = getStrokeColor();

	return (
		<Card
			className="ppq-question-stem-card"
			title={
				<Space>
					<Title level={4} style={{ margin: 0 }}>
						{__('Question Text', 'pressprimer-quiz')} <span style={{ color: '#ff4d4f' }}>*</span>
					</Title>
					<Tooltip title={__('Enter the main question text. You can use the formatting tools to add emphasis, lists, links, or images.', 'pressprimer-quiz')}>
						<QuestionCircleOutlined style={{ color: '#8c8c8c' }} />
					</Tooltip>
				</Space>
			}
			extra={
				<Space>
					<Text type="secondary" style={{ fontSize: 13 }}>
						{charCount.toLocaleString()} / {maxChars.toLocaleString()}
					</Text>
					<Progress
						type="circle"
						percent={percentUsed}
						strokeColor={strokeColor}
						width={40}
						format={() => ''}
					/>
				</Space>
			}
			style={{ marginBottom: 24 }}
		>
			<div>
				<textarea
					ref={editorRef}
					id={editorId}
					name="stem"
					className="wp-editor-area"
					style={{ width: '100%', minHeight: 300 }}
					defaultValue={value || ''}
				/>
			</div>
			<ImageUploadModal
				isOpen={imageModalOpen}
				onClose={() => setImageModalOpen(false)}
				onUpload={handleImageUpload}
			/>
			<MathInsertModal
				open={mathModalOpen}
				onClose={() => setMathModalOpen(false)}
				onInsert={handleMathInsert}
			/>
		</Card>
	);
};

export default StemEditor;
